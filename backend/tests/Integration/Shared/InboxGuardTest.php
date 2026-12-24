<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Tenancy\TenantNotResolved;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\InboxGuard;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use Tests\Support\Messaging\AddingConsumer;

mutates(InboxGuard::class);

/*
 * ADR-0001 Conformidade: a consumer receiving the same event twice produces the
 * same state. AddingConsumer adds the amount on each run, so without the guard a
 * repeat would double the total.
 */

beforeEach(function (): void {
    AddingConsumer::reset();
    $this->clock = new FrozenClock('2026-03-10 09:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    $this->clinic = new Uuid('01936a00-0000-7000-8000-00000000000a');
    $this->tenant = app(TenantContext::class);
    $this->tenant->enter(new Tenant($this->clinic, new DateTimeZone('America/Sao_Paulo')));
    $this->message = new IntegrationMessage(
        Uuid::generate($this->clock),
        'testing.something_happened.v1',
        $this->clinic,
        $this->clock->now(),
        ['counter' => 'default', 'amount' => 5],
    );
    $this->deliver = fn (IntegrationMessage $message, string $consumer = AddingConsumer::class): bool => app(InboxGuard::class)
        ->handle($consumer, $message, fn () => app(AddingConsumer::class)->handle($message));
});

afterEach(function (): void {
    $this->tenant->leave();
});

test('ADR-0001: a consumer receiving the same event twice produces the same state', function (): void {
    $first = ($this->deliver)($this->message);
    $second = ($this->deliver)($this->message);

    expect($first)->toBeTrue()
        ->and($second)->toBeFalse()
        ->and(AddingConsumer::total())->toBe(5)
        ->and(AddingConsumer::$runs)->toHaveCount(1);
});

test('ADR-0001: the inbox records the consumer, the event, the clinic and when it was processed', function (): void {
    ($this->deliver)($this->message);

    $row = DB::table('shared.inbox_processed')->first();

    expect($row->consumer)->toBe(AddingConsumer::class)
        ->and($row->event_id)->toBe($this->message->eventId->value)
        ->and($row->clinic_id)->toBe($this->clinic->value)
        ->and(Timestamp::parse($row->processed_at)->format('Y-m-d H:i'))->toBe('2026-03-10 12:00');
});

test('ADR-0001: each consumer processes the same event once, independently of the others', function (): void {
    ($this->deliver)($this->message, 'Testing\\FirstConsumer');
    ($this->deliver)($this->message, 'Testing\\SecondConsumer');
    ($this->deliver)($this->message, 'Testing\\FirstConsumer');

    expect(AddingConsumer::total())->toBe(10)
        ->and(DB::table('shared.inbox_processed')->count())->toBe(2);
});

test('ADR-0001: different events are all processed', function (): void {
    $other = new IntegrationMessage(Uuid::generate($this->clock), 'testing.something_happened.v1', $this->clinic, $this->clock->now(), ['counter' => 'default', 'amount' => 2]);

    ($this->deliver)($this->message);
    ($this->deliver)($other);

    expect(AddingConsumer::total())->toBe(7);
});

test('ADR-0001: when the consumer fails, nothing is recorded and the next delivery processes the event', function (): void {
    AddingConsumer::$failNext = true;

    expect(fn () => ($this->deliver)($this->message))->toThrow(RuntimeException::class, 'Falha simulada');

    expect(AddingConsumer::total())->toBe(0)
        ->and(DB::table('shared.inbox_processed')->count())->toBe(0);

    expect(($this->deliver)($this->message))->toBeTrue()
        ->and(AddingConsumer::total())->toBe(5);
});

test('ADR-0004: the inbox needs the tenant of the event', function (): void {
    $this->tenant->leave();

    expect(fn () => ($this->deliver)($this->message))->toThrow(TenantNotResolved::class)
        ->and(AddingConsumer::$runs)->toBe([]);
});
