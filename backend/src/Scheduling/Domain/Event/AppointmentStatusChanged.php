<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain\Event;

use DateTimeImmutable;
use OdontoApp\Scheduling\Domain\AppointmentStatus;
use OdontoApp\Shared\Domain\Event\DomainEvent;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The status of an appointment changed, by someone, with an optional reason (RN-AGE-034, RN-AGE-036). */
final readonly class AppointmentStatusChanged extends DomainEvent
{
    public function __construct(
        Uuid $eventId,
        Uuid $appointmentId,
        DateTimeImmutable $occurredAt,
        public AppointmentStatus $from,
        public AppointmentStatus $to,
        public Uuid $changedBy,
        public ?FreeText $reason,
    ) {
        parent::__construct($eventId, $appointmentId, $occurredAt);
    }
}
