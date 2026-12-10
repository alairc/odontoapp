<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Context;

use Illuminate\Log\Context\Repository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Correlation ID of the current request, job or command (ADR-0002 §2).
 *
 * Kept in Laravel's Context, which adds it to every log line and carries it into
 * the queued jobs dispatched from here. The outbox stores it with each event, and
 * problem+json returns it so the user can quote it to support.
 */
final readonly class CorrelationId
{
    public const string HEADER = 'X-Correlation-Id';

    public const string KEY = 'correlation_id';

    /** Any UUID, as browsers generate them (crypto.randomUUID). */
    private const string ACCEPTED = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';

    public function __construct(
        private Repository $context,
        private Clock $clock,
    ) {}

    public function current(): ?string
    {
        $value = $this->context->get(self::KEY);

        return is_string($value) ? $value : null;
    }

    /** The current ID, creating one when there is none (console, scheduler). */
    public function currentOrNew(): string
    {
        return $this->current() ?? $this->use(null);
    }

    /**
     * Adopts the ID received from the client when it is a UUID; otherwise (absent,
     * malformed, too long, an attempt to inject text into the logs) creates one.
     */
    public function use(?string $received): string
    {
        $id = $received !== null && preg_match(self::ACCEPTED, strtolower(trim($received))) === 1
            ? strtolower(trim($received))
            : Uuid::generate($this->clock)->value;

        $this->context->add(self::KEY, $id);

        return $id;
    }
}
