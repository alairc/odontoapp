<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Marks or clears "reminder done" on a scheduled or confirmed appointment,
 * with schedule.manage (RN-AGE-031, RN-AGE-048). The mark keeps who and when;
 * the status does not change.
 *
 * @phpstan-import-type AppointmentData from AppointmentView
 */
#[RequiresPermission(Permissions::SCHEDULE_MANAGE)]
final readonly class MarkAppointmentReminder
{
    public function __construct(
        private Authorizer $authorizer,
        private AppointmentRepository $appointments,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return AppointmentData
     *
     * @throws DomainException FORBIDDEN, APPOINTMENT_NOT_FOUND, VERSION_CONFLICT or REMINDER_NOT_ALLOWED
     */
    public function handle(Actor $actor, Uuid $appointmentId, int $version, bool $done): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::SCHEDULE_MANAGE));

        return $this->transactions->transactional(function () use ($actor, $appointmentId, $version, $done): array {
            $appointment = $this->appointments->get($appointmentId);
            $appointment->assertVersion($version);
            $appointment->markReminder($done, $actor->userId, $this->clock->now());
            $this->appointments->save($appointment);

            $this->audit->record(new AuditEntry(
                $done ? 'scheduling.appointment_reminder_marked' : 'scheduling.appointment_reminder_cleared',
                'scheduling.appointment',
                $appointment->id(),
                $actor->userId,
                [],
            ));

            return AppointmentView::of($appointment, $this->clock->timeZone(), $this->appointments->statusHistory($appointment->id()));
        });
    }
}
