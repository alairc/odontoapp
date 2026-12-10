<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\Event;

use DateTimeImmutable;
use DateTimeZone;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Something that happened inside an aggregate (ADR-0001 §3). Domain events stay
 * inside the module; what other modules see are the V1 integration events of
 * Contracts, written to the outbox in the same transaction (rule 6).
 *
 * Each event is a final readonly class extending this one:
 *
 *     final readonly class AppointmentCancelled extends DomainEvent
 *     {
 *         public function __construct(Uuid $eventId, Uuid $appointmentId, DateTimeImmutable $occurredAt, public string $reason)
 *         {
 *             parent::__construct($eventId, $appointmentId, $occurredAt);
 *         }
 *     }
 */
abstract readonly class DomainEvent
{
    /** When it happened, always in UTC. */
    public DateTimeImmutable $occurredAt;

    public function __construct(
        public Uuid $eventId,
        public Uuid $aggregateId,
        DateTimeImmutable $occurredAt,
    ) {
        $this->occurredAt = $occurredAt->setTimezone(new DateTimeZone('UTC'));
    }
}
