<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\Scheduling\Contracts\Events\V1\AppointmentAttendanceReverted;
use OdontoApp\Scheduling\Contracts\Events\V1\AppointmentAttended;
use OdontoApp\Scheduling\Contracts\Events\V1\AppointmentCancelled;
use OdontoApp\Scheduling\Contracts\Events\V1\AppointmentConfirmed;
use OdontoApp\Scheduling\Contracts\Events\V1\AppointmentEvent;
use OdontoApp\Scheduling\Contracts\Events\V1\AppointmentMissed;
use OdontoApp\Scheduling\Contracts\Events\V1\AppointmentRescheduled as AppointmentRescheduledV1;
use OdontoApp\Scheduling\Contracts\Events\V1\AppointmentReturnedToScheduled;
use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentStatus;
use OdontoApp\Scheduling\Domain\Event\AppointmentRescheduled;
use OdontoApp\Scheduling\Domain\Event\AppointmentStatusChanged;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Publishes, to the outbox, the V1 event of each change an appointment
 * recorded (RN-AGE-034, rule 6). Called inside the transaction that saved it.
 */
final readonly class AppointmentEvents
{
    public function __construct(private EventPublisher $events) {}

    public function publish(Appointment $appointment, Uuid $by): void
    {
        foreach ($appointment->releaseEvents() as $event) {
            $class = match (true) {
                $event instanceof AppointmentRescheduled => AppointmentRescheduledV1::class,
                $event instanceof AppointmentStatusChanged => self::statusEvent($event),
                default => null,
            };

            if ($class !== null) {
                $this->events->publish(new $class(
                    $event->eventId,
                    $event->occurredAt,
                    $appointment->id(),
                    $appointment->clinicId(),
                    $appointment->professionalId(),
                    $appointment->patientId(),
                    $appointment->kind()->value,
                    $appointment->startsAt(),
                    $appointment->endsAt(),
                    $by,
                ));
            }
        }
    }

    /**
     * @return class-string<AppointmentEvent>
     */
    private static function statusEvent(AppointmentStatusChanged $event): string
    {
        return match ($event->to) {
            AppointmentStatus::Confirmed => $event->from === AppointmentStatus::Attended ? AppointmentAttendanceReverted::class : AppointmentConfirmed::class,
            AppointmentStatus::Cancelled => AppointmentCancelled::class,
            AppointmentStatus::Missed => AppointmentMissed::class,
            AppointmentStatus::Attended => AppointmentAttended::class,
            AppointmentStatus::Scheduled => AppointmentReturnedToScheduled::class,
        };
    }
}
