<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Fixtures;

use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Event\DomainEvent;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Technical aggregate used only to test AggregateRoot: no business rule.
 */
final class Counter extends AggregateRoot
{
    private function __construct(private readonly Uuid $id, private int $value) {}

    public static function start(Uuid $id): self
    {
        return new self($id, 0);
    }

    public static function restore(Uuid $id, int $value, int $version): self
    {
        $counter = new self($id, $value);
        $counter->restoreVersion($version);

        return $counter;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function value(): int
    {
        return $this->value;
    }

    public function increment(Clock $clock): void
    {
        $this->value++;
        $this->recordThat(new CounterIncremented(Uuid::generate($clock), $this->id, $clock->now(), $this->value));
    }

    /** Tries to record an event about another aggregate: must be refused. */
    public function recordForeign(DomainEvent $event): void
    {
        $this->recordThat($event);
    }
}
