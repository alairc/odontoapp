<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\Event;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * An event other modules may react to (ADR-0001 §5). Each one is a final readonly
 * class in <Module>\Contracts\Events\V1; an incompatible change creates V2.
 *
 * It lives in the shared domain because Contracts may depend only on it.
 * The EventPublisher writes it to the outbox in the aggregate's transaction
 * (rule 6); consumers receive it as an IntegrationMessage.
 */
interface IntegrationEvent
{
    /** "<module>.<event>.v<N>", e.g. "scheduling.appointment_cancelled.v1". */
    public static function name(): string;

    public function eventId(): Uuid;

    public function occurredAt(): DateTimeImmutable;

    /**
     * What the consumers need, JSON-serialisable, with snake_case keys. IDs as
     * strings, money as cents. No clinical content (S-10).
     *
     * @return array<string, mixed>
     */
    public function payload(): array;
}
