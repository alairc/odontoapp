<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\WorkingHours;

use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Scheduling\Application\Appointments\AffectedAppointments;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Scheduling\Domain\Agenda;
use OdontoApp\Scheduling\Domain\AgendaRepository;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Reason;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Changes the grid of a professional's agenda from a chosen day on, today by
 * default (RN-AGE-002, RN-AGE-006, RN-AGE-007, RN-AGE-021), with
 * schedule.configure (RN-AGE-048). The appointments already booked stay as they
 * are (RN-AGE-007): the answer lists the active ones, from that day on, that
 * the new grid no longer takes (outside the hours, off the slots or on a
 * weekly block, D-064), for the reception to reschedule or keep.
 *
 * @phpstan-import-type AffectedData from AffectedAppointments
 */
#[RequiresPermission(Permissions::SCHEDULE_CONFIGURE)]
final readonly class ChangeWorkingHours
{
    public function __construct(
        private Authorizer $authorizer,
        private ProfessionalAgendas $professionals,
        private AgendaRepository $agendas,
        private AppointmentRepository $appointments,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
        private AffectedAppointments $affected,
    ) {}

    /**
     * @return list<AffectedData> the appointments the new grid no longer takes
     *
     * @throws DomainException FORBIDDEN, PROFESSIONAL_NOT_FOUND, VERSION_CONFLICT, or VALIDATION_FAILED with every broken field
     */
    public function handle(ChangeWorkingHoursCommand $command): array
    {
        $this->authorizer->check($command->actor, new Permission(Permissions::SCHEDULE_CONFIGURE));
        $this->professionals->assertHasAgenda($command->professionalId);

        $today = CalendarDate::of($this->clock->today());
        $violations = new Violations;
        $effectiveFrom = $command->effectiveFrom === null
            ? $today
            : $violations->collect('effective_from', static fn (): CalendarDate => new CalendarDate((string) $command->effectiveFrom));
        $workingHours = $violations->collectAll(static fn (): WorkingHours => WorkingHours::fromInput($command->workingHours));

        if ($effectiveFrom !== null) {
            $inPast = Agenda::effectiveFromViolation($effectiveFrom, $today);

            if ($inPast !== null) {
                $violations->add($inPast);
            }
        }

        $violations->throwIfAny();

        /** @var CalendarDate $effectiveFrom */
        /** @var WorkingHours $workingHours */
        return $this->transactions->transactional(function () use ($command, $effectiveFrom, $workingHours, $today): array {
            $now = $this->clock->now();
            $agenda = $this->agendas->findByProfessional($command->professionalId)
                ?? Agenda::open(Uuid::generate($this->clock), $this->tenant->clinicId(), $command->professionalId, $now);

            $agenda->changeWorkingHours($workingHours, $effectiveFrom, $today, $now);
            $this->agendas->save($agenda);

            $this->audit->record(new AuditEntry(
                'scheduling.working_hours_changed',
                'scheduling.agenda',
                $agenda->id(),
                $command->actor->userId,
                ['professional_id' => $command->professionalId->value, 'effective_from' => $effectiveFrom->value],
            ));

            return $this->affected($command->professionalId, $workingHours, $effectiveFrom);
        });
    }

    /**
     * @return list<AffectedData>
     */
    private function affected(Uuid $professionalId, WorkingHours $grid, CalendarDate $from): array
    {
        $affected = [];

        foreach ($this->appointments->activeBetween($professionalId, $from->midnight($this->clock->timeZone())) as $appointment) {
            $time = $appointment->time();
            $problems = [
                ...array_map(static fn (Violation $violation): string => $violation->code, $grid->offSlotViolations($time)),
                ...array_map(static fn (Reason $reason): string => $reason->code, $grid->refusals($time)),
            ];

            if ($problems !== []) {
                $affected[] = [$appointment, array_values(array_unique($problems))];
            }
        }

        return $this->affected->list($affected);
    }
}
