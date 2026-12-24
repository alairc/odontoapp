<?php

declare(strict_types=1);

namespace Tests\Support\Messaging;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Integration event used only by the tests of the outbox and the inbox. */
final readonly class SomethingHappened implements IntegrationEvent
{
    public const string NAME = 'testing.something_happened.v1';

    public function __construct(
        private Uuid $eventId,
        private DateTimeImmutable $occurredAt,
        public string $counter = 'default',
        public int $amount = 1,
    ) {}

    public static function name(): string
    {
        return self::NAME;
    }

    public function eventId(): Uuid
    {
        return $this->eventId;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return ['counter' => $this->counter, 'amount' => $this->amount, 'note' => 'ação concluída'];
    }
}
