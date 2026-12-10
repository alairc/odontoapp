<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Fixtures;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Event\DomainEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

final readonly class CounterIncremented extends DomainEvent
{
    public function __construct(Uuid $eventId, Uuid $counterId, DateTimeImmutable $occurredAt, public int $value)
    {
        parent::__construct($eventId, $counterId, $occurredAt);
    }
}
