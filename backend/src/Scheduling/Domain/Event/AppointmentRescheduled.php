<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain\Event;

use DateTimeImmutable;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Shared\Domain\Event\DomainEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** An appointment moved to another time on the same agenda (RN-AGE-013); the old time is free. */
final readonly class AppointmentRescheduled extends DomainEvent
{
    public function __construct(
        Uuid $eventId,
        Uuid $appointmentId,
        DateTimeImmutable $occurredAt,
        public AppointmentTime $from,
        public AppointmentTime $to,
    ) {
        parent::__construct($eventId, $appointmentId, $occurredAt);
    }
}
