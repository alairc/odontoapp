<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Event\DomainEvent;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Unit\Shared\Fixtures\Counter;
use Tests\Unit\Shared\Fixtures\CounterIncremented;

mutates(AggregateRoot::class, DomainEvent::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-03-10 23:30', 'America/Manaus');
    $this->id = Uuid::generate($this->clock);
});

test('ADR-0001: an aggregate records its events in order and releases them once', function (): void {
    $counter = Counter::start($this->id);

    $counter->increment($this->clock);
    $this->clock->advance('PT1M');
    $counter->increment($this->clock);

    expect($counter->pendingEvents())->toHaveCount(2)
        ->and($counter->pendingEvents())->toHaveCount(2);

    $events = $counter->releaseEvents();

    expect($events)->toHaveCount(2)
        ->and($events[0])->toBeInstanceOf(CounterIncremented::class)
        ->and(array_map(fn (CounterIncremented $e): int => $e->value, $events))->toBe([1, 2])
        ->and($counter->releaseEvents())->toBe([])
        ->and($counter->pendingEvents())->toBe([]);
});

test('ADR-0001: an aggregate only records events about itself', function (): void {
    $counter = Counter::start($this->id);
    $other = new CounterIncremented(Uuid::generate($this->clock), Uuid::generate($this->clock), $this->clock->now(), 1);

    expect(fn () => $counter->recordForeign($other))->toThrow(InvalidArgumentException::class, 'only records its own events')
        ->and($counter->pendingEvents())->toBe([]);
});

test('ADR-0001: a new aggregate has version 0 and each save adds one', function (): void {
    $counter = Counter::start($this->id);
    expect($counter->version())->toBe(0);

    $counter->markPersisted();
    expect($counter->version())->toBe(1);

    $counter->markPersisted();
    expect($counter->version())->toBe(2);
});

test('ADR-0001: an aggregate rebuilt from storage keeps its version', function (): void {
    $counter = Counter::restore($this->id, 7, 3);

    expect($counter->version())->toBe(3)
        ->and($counter->value())->toBe(7)
        ->and($counter->id()->equals($this->id))->toBeTrue()
        ->and($counter->pendingEvents())->toBe([]);

    expect(Counter::restore($this->id, 0, 1)->version())->toBe(1);
});

test('ADR-0001: a stored aggregate never has version 0 or less', function (int $version): void {
    expect(fn () => Counter::restore($this->id, 0, $version))->toThrow(InvalidArgumentException::class, "got {$version}");
})->with([0, -1]);

test('ADR-0002: editing an older version is a conflict (409)', function (int $expected): void {
    $counter = Counter::restore($this->id, 7, 3);

    try {
        $counter->assertVersion($expected);
        $this->fail('Expected VERSION_CONFLICT.');
    } catch (DomainException $error) {
        expect($error->errorCode)->toBe('VERSION_CONFLICT')
            ->and($error->kind)->toBe(ErrorKind::Conflict)
            ->and($error->kind->httpStatus())->toBe(409);
    }
})->with(['older' => 2, 'newer' => 4]);

test('ADR-0002: the current version passes the check', function (): void {
    $counter = Counter::restore($this->id, 7, 3);

    $counter->assertVersion(3);

    expect($counter->version())->toBe(3);
});

test('ADR-0001: a domain event keeps its IDs and the instant in UTC', function (): void {
    $eventId = Uuid::generate($this->clock);
    $event = new CounterIncremented($eventId, $this->id, $this->clock->now(), 5);

    expect($event->eventId)->toBe($eventId)
        ->and($event->aggregateId)->toBe($this->id)
        ->and($event->value)->toBe(5)
        ->and($event->occurredAt->format(DATE_ATOM))->toBe('2026-03-11T03:30:00+00:00')
        ->and($event->occurredAt->getTimezone()->getName())->toBe('UTC');
});
