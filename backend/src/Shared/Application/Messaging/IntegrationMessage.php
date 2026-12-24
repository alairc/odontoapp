<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Messaging;

use DateTimeImmutable;
use DateTimeZone;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * An integration event as a consumer receives it, read back from the outbox:
 * the name and payload of the V1 contract, plus the clinic it belongs to.
 */
final readonly class IntegrationMessage
{
    /** In UTC. */
    public DateTimeImmutable $occurredAt;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public Uuid $eventId,
        public string $name,
        public Uuid $clinicId,
        DateTimeImmutable $occurredAt,
        public array $payload,
        public ?string $correlationId = null,
    ) {
        $this->occurredAt = $occurredAt->setTimezone(new DateTimeZone('UTC'));
    }
}
