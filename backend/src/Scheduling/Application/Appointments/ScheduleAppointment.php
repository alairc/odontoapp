<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Scheduling\Application\WorkingHours\ProfessionalAgendas;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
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
        private AppointmentForm $form,
        private AppointmentRepository $appointments,
        private AppointmentChecks $checks,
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
        $draft = $this->form->read($command, $violations);
        $violations->throwIfAny();

        /** @var AppointmentDraft $draft */
        $time = $draft->time;
        $this->checks->assertFree($command->professionalId, $time, $this->form->gridOn($command->professionalId, $time->date));
        $this->checks->assertConfirmed($command->professionalId, $draft->patientId, $time, $command->confirmations);

        return $this->transactions->transactional(function () use ($command, $draft, $time): array {
            $timeZone = $this->clock->timeZone();
            $appointment = $draft->book(Uuid::generate($this->clock), $this->tenant->clinicId(), $time, $timeZone, $command->actor->userId, $this->clock->now());

            $this->appointments->save($appointment);

            $this->audit->record($draft->auditEntry($appointment, $command->actor->userId, $command->confirmations));

            return AppointmentView::of($appointment, $timeZone);
        });
    }
}
