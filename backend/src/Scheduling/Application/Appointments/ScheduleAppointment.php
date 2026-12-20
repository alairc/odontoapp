<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use LogicException;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Scheduling\Application\WorkingHours\ProfessionalAgendas;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Scheduling\Domain\AgendaRepository;
use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentKind;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Books a treatment or a commitment on a professional's agenda, with
 * schedule.manage (RN-AGE-048):
 *
 * 1. the form, all at once: kind, day and times on the slots of the grid
 *    (RN-AGE-003, RN-AGE-005), an active patient for a treatment (RN-AGE-011),
 *    a description for a commitment (RN-AGE-012), the note (RN-AGE-015);
 * 2. the time is free (RN-AGE-006, RN-AGE-010, RN-AGE-020);
 * 3. the warnings are confirmed (RN-AGE-014, RN-AGE-016).
 *
 * Two requests for the same time can both pass step 2; the database keeps only
 * the first (T-156, CA-AGE-003) and the other gets APPOINTMENT_CONFLICT.
 *
 * @phpstan-import-type AppointmentData from AppointmentView
 */
#[RequiresPermission(Permissions::SCHEDULE_MANAGE)]
final readonly class ScheduleAppointment
{
    public function __construct(
        private Authorizer $authorizer,
        private ProfessionalAgendas $professionals,
        private AgendaRepository $agendas,
        private AppointmentRepository $appointments,
        private AppointmentChecks $checks,
        private ClinicPatients $patients,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return AppointmentData
     *
     * @throws DomainException FORBIDDEN, PROFESSIONAL_NOT_FOUND, VALIDATION_FAILED, OUTSIDE_WORKING_HOURS,
     *                         SLOT_BLOCKED, APPOINTMENT_CONFLICT or CONFIRMATION_REQUIRED
     */
    public function handle(ScheduleAppointmentCommand $command): array
    {
        $this->authorizer->check($command->actor, new Permission(Permissions::SCHEDULE_MANAGE));
        $this->professionals->assertHasAgenda($command->professionalId);

        $violations = new Violations;
        $kind = AppointmentKind::tryFrom((string) $command->kind);

        if ($kind === null) {
            $violations->add(new Violation('APPOINTMENT_KIND_INVALID', 'Escolha atendimento ou compromisso.', 'kind'));
        }

        $time = $violations->collectAll(static fn (): AppointmentTime => AppointmentTime::fromInput($command->date, $command->start, $command->end));
        $grid = $time === null ? null : $this->gridOn($command->professionalId, $time);

        foreach ($time === null || $grid === null ? [] : $grid->offSlotViolations($time) as $offSlot) {
            $violations->add($offSlot);
        }

        $patientId = $kind === AppointmentKind::Treatment ? $this->patient($command->patientId, $violations) : null;
        $description = $kind === AppointmentKind::Commitment
            ? $violations->collect('description', static fn (): FreeText => new FreeText((string) $command->description, Appointment::TEXT_MAX_LENGTH))
            : null;
        $note = $violations->collect('note', static fn (): ?FreeText => FreeText::optional($command->note, Appointment::TEXT_MAX_LENGTH));

        $violations->throwIfAny();

        /** @var AppointmentKind $kind */
        /** @var AppointmentTime $time */
        /** @var WorkingHours $grid */
        $this->checks->assertFree($command->professionalId, $time, $grid);
        $this->checks->assertConfirmed($command->professionalId, $patientId, $time, $command->confirmations);

        return $this->transactions->transactional(function () use ($command, $kind, $time, $patientId, $description, $note): array {
            $id = Uuid::generate($this->clock);
            $now = $this->clock->now();
            $timeZone = $this->clock->timeZone();
            $clinicId = $this->tenant->clinicId();

            $appointment = $patientId !== null
                ? Appointment::scheduleTreatment($id, $clinicId, $command->professionalId, $patientId, $time, $note, $timeZone, $command->actor->userId, $now)
                : Appointment::scheduleCommitment($id, $clinicId, $command->professionalId, $description ?? throw new LogicException('A commitment has a description.'), $time, $note, $timeZone, $command->actor->userId, $now);

            $this->appointments->save($appointment);

            $this->audit->record(new AuditEntry(
                'scheduling.appointment_scheduled',
                'scheduling.appointment',
                $appointment->id(),
                $command->actor->userId,
                [
                    'professional_id' => $command->professionalId->value,
                    'kind' => $kind->value,
                    'date' => $time->date->value,
                    'start' => $time->start->value(),
                    'end' => $time->end->value(),
                    'confirmations' => implode(',', $command->confirmations),
                ],
            ));

            return AppointmentView::of($appointment, $timeZone);
        });
    }

    /** The grid in force on the day: the agenda's version, or the default grid before its first change (T-159). */
    private function gridOn(Uuid $professionalId, AppointmentTime $time): WorkingHours
    {
        return $this->agendas->findByProfessional($professionalId)?->workingHoursOn($time->date) ?? WorkingHours::defaults();
    }

    /** An active patient of the clinic (RN-AGE-011); a removed one or one of another clinic is not found. */
    private function patient(?string $patientId, Violations $violations): ?Uuid
    {
        if ($patientId === null || trim($patientId) === '') {
            $violations->add(new Violation('PATIENT_REQUIRED', 'Escolha o paciente.', 'patient_id'));

            return null;
        }

        $id = $violations->collect('patient_id', static fn (): Uuid => new Uuid($patientId));

        if ($id !== null && ! $this->patients->isActivePatient($id)) {
            $violations->add(new Violation('PATIENT_NOT_FOUND', 'Escolha um paciente ativo da clínica.', 'patient_id'));

            return null;
        }

        return $id;
    }
}
