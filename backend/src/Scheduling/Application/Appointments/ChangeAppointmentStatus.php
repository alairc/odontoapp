<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Scheduling\Domain\AppointmentStatus;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Changes the status of an appointment along RN-AGE-030, with schedule.manage
 * (RN-AGE-048). Cancelled and missed free the time (RN-AGE-032); coming back
 * from them needs the time still free. Each change is kept in the history,
 * with who, when and the reason, and publishes its event (RN-AGE-034).
 *
 * @phpstan-import-type AppointmentData from AppointmentView
 */
#[RequiresPermission(Permissions::SCHEDULE_MANAGE)]
final readonly class ChangeAppointmentStatus
{
    public function __construct(
        private Authorizer $authorizer,
        private AppointmentRepository $appointments,
        private AppointmentChecks $checks,
        private AppointmentEvents $events,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return AppointmentData
     *
     * @throws DomainException FORBIDDEN, APPOINTMENT_NOT_FOUND, VERSION_CONFLICT, VALIDATION_FAILED,
     *                         INVALID_STATUS_TRANSITION, APPOINTMENT_NOT_STARTED or APPOINTMENT_CONFLICT
     */
    public function handle(Actor $actor, Uuid $appointmentId, int $version, ?string $status, ?string $reason): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::SCHEDULE_MANAGE));

        $appointment = $this->appointments->get($appointmentId);
        $appointment->assertVersion($version);

        $violations = new Violations;
        $to = AppointmentStatus::tryFrom((string) $status);

        if ($to === null) {
            $violations->add(new Violation('STATUS_INVALID', 'Escolha um status válido.', 'status'));
        }

        $note = $violations->collect('reason', static fn (): ?FreeText => FreeText::optional($reason, Appointment::TEXT_MAX_LENGTH));
        $violations->throwIfAny();

        /** @var AppointmentStatus $to */
        $from = $appointment->status();
        $now = $this->clock->now();
        $appointment->changeStatus($to, $note, $actor->userId, Uuid::generate($this->clock), $now, CalendarDate::of($this->clock->today()));

        if (! $from->isActive() && $to->isActive()) {
            $this->checks->assertNoConflict($appointment->professionalId(), $appointment->time(), $appointment->id());
        }

        return $this->transactions->transactional(function () use ($actor, $appointment, $from, $to): array {
            $this->appointments->save($appointment);
            $this->events->publish($appointment, $actor->userId);

            $this->audit->record(new AuditEntry(
                'scheduling.appointment_status_changed',
                'scheduling.appointment',
                $appointment->id(),
                $actor->userId,
                ['from' => $from->value, 'to' => $to->value],
            ));

            return AppointmentView::of($appointment, $this->clock->timeZone(), $this->appointments->statusHistory($appointment->id()));
        });
    }
}
