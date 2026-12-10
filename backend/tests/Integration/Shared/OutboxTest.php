<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Tenancy\TenantNotResolved;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Context\CorrelationId;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxEventPublisher;
use OdontoApp\Shared\Infrastructure\Persistence\DatabaseTransactionManager;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use Tests\Support\Messaging\SomethingHappened;

mutates(OutboxEventPublisher::class, DatabaseTransactionManager::class, Timestamp::class);

/*
 * Rule 6 (ADR-0001 §5): the event goes to the outbox in the same transaction as
 * the aggregate. testing.records stands for the aggregate's table.
 */

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-03-10 23:30:15.250', 'America/Manaus');
    $this->app->instance(Clock::class, $this->clock);
    $this->clinic = new Uuid('01936a00-0000-7000-8000-00000000000a');
    $this->tenant = app(TenantContext::class);
    $this->tenant->enter(new Tenant($this->clinic, new DateTimeZone('America/Manaus')));
});

afterEach(function (): void {
    $this->tenant->leave();
});

function saveRecordAndPublish(string $label, IntegrationEvent ...$events): void
{
    app(TransactionManager::class)->transactional(function () use ($label, $events): void {
        DB::table('testing.records')->insert(['id' => (string) Uuid::generate(app(Clock::class)), 'label' => $label]);
        app(EventPublisher::class)->publish(...$events);
    });
}

test('ADR-0001: the event is stored with its clinic, time zone, payload and correlation ID', function (): void {
    app(CorrelationId::class)->use('0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b');
    $event = new SomethingHappened(Uuid::generate($this->clock), $this->clock->now(), 'agenda', 3);

    saveRecordAndPublish('primeiro', $event);

    $row = DB::table('shared.outbox_messages')->first();

    expect($row->event_id)->toBe($event->eventId()->value)
        ->and($row->event_name)->toBe('testing.something_happened.v1')
        ->and($row->clinic_id)->toBe($this->clinic->value)
        ->and($row->time_zone)->toBe('America/Manaus')
        ->and(json_decode($row->payload, true))->toBe(['note' => 'ação concluída', 'amount' => 3, 'counter' => 'agenda'])
        ->and($row->correlation_id)->toBe('0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b')
        ->and(Timestamp::parse($row->occurred_at)->format('Y-m-d H:i:s.v'))->toBe('2026-03-11 03:30:15.250')
        ->and(Timestamp::parse($row->recorded_at)->format('Y-m-d H:i:s.v'))->toBe('2026-03-11 03:30:15.250')
        ->and($row->published_at)->toBeNull();
});

test('ADR-0001: several events of one operation go to the outbox together, in order', function (): void {
    $first = new SomethingHappened(Uuid::generate($this->clock), $this->clock->now(), 'a');
    $second = new SomethingHappened(Uuid::generate($this->clock), $this->clock->now(), 'b');

    saveRecordAndPublish('dois eventos', $first, $second);

    expect(DB::table('shared.outbox_messages')->pluck('event_id')->sort()->values()->all())
        ->toBe(collect([$first->eventId()->value, $second->eventId()->value])->sort()->values()->all());
});

test('ADR-0001: when the aggregate\'s transaction rolls back, its events are discarded too', function (): void {
    $event = new SomethingHappened(Uuid::generate($this->clock), $this->clock->now());

    expect(fn () => app(TransactionManager::class)->transactional(function () use ($event): void {
        DB::table('testing.records')->insert(['id' => (string) Uuid::generate($this->clock), 'label' => 'desfeito']);
        app(EventPublisher::class)->publish($event);

        throw new RuntimeException('falha depois de salvar');
    }))->toThrow(RuntimeException::class, 'falha depois de salvar');

    expect(DB::table('testing.records')->count())->toBe(0)
        ->and(DB::table('shared.outbox_messages')->count())->toBe(0);
});

test('ADR-0001: the transaction manager returns the work\'s result and nests in an outer transaction', function (): void {
    $transactions = app(TransactionManager::class);

    $level = $transactions->transactional(fn (): int => $transactions->transactional(fn (): int => DB::transactionLevel()));

    expect($level)->toBe(2)->and(DB::transactionLevel())->toBe(0);
});

test('ADR-0001: publishing outside a transaction is refused (the event could outlive a failed save)', function (): void {
    $event = new SomethingHappened(Uuid::generate($this->clock), $this->clock->now());

    expect(fn () => app(EventPublisher::class)->publish($event))->toThrow(LogicException::class, 'inside the transaction')
        ->and(DB::table('shared.outbox_messages')->count())->toBe(0);
});

test('ADR-0001: publishing nothing does nothing, even outside a transaction', function (): void {
    app(EventPublisher::class)->publish();

    expect(DB::table('shared.outbox_messages')->count())->toBe(0);
});

test('ADR-0001: an event name outside "module.event.vN" is refused', function (string $name): void {
    $event = new class(Uuid::generate($this->clock), $this->clock->now()) implements IntegrationEvent
    {
        public static string $name = '';

        public function __construct(private Uuid $id, private DateTimeImmutable $at) {}

        public static function name(): string
        {
            return self::$name;
        }

        public function eventId(): Uuid
        {
            return $this->id;
        }

        public function occurredAt(): DateTimeImmutable
        {
            return $this->at;
        }

        public function payload(): array
        {
            return [];
        }
    };
    $event::$name = $name;

    expect(fn () => saveRecordAndPublish('nome inválido', $event))->toThrow(InvalidArgumentException::class, 'module.event.v1')
        ->and(DB::table('shared.outbox_messages')->count())->toBe(0);
})->with([
    'no version' => ['scheduling.appointment_cancelled'],
    'version zero' => ['scheduling.appointment_cancelled.v0'],
    'upper case' => ['Scheduling.AppointmentCancelled.v1'],
    'trailing newline' => ["scheduling.appointment_cancelled.v1\n"],
    'text before' => ['x scheduling.appointment_cancelled.v1'],
]);

test('ADR-0004: an event cannot be published without a tenant', function (): void {
    $this->tenant->leave();
    $event = new SomethingHappened(Uuid::generate($this->clock), $this->clock->now());

    expect(fn () => saveRecordAndPublish('sem clínica', $event))->toThrow(TenantNotResolved::class)
        ->and(DB::table('testing.records')->count())->toBe(0);
});

test('ADR-0004: the outbox shows a clinic only its own messages', function (): void {
    saveRecordAndPublish('clínica A', new SomethingHappened(Uuid::generate($this->clock), $this->clock->now()));
    $this->tenant->leave();

    $this->tenant->enter(new Tenant(new Uuid('01936a00-0000-7000-8000-00000000000b'), new DateTimeZone('America/Sao_Paulo')));

    expect(DB::table('shared.outbox_messages')->count())->toBe(0);

    $this->tenant->leave();

    expect(DB::table('shared.outbox_messages')->count())->toBe(0);
});

test('ADR-0001: a payload that is not valid JSON fails the publish (and the transaction)', function (): void {
    $event = new SomethingHappened(Uuid::generate($this->clock), $this->clock->now(), "\xB1\x31");

    expect(fn () => saveRecordAndPublish('payload inválido', $event))->toThrow(JsonException::class)
        ->and(DB::table('testing.records')->count())->toBe(0);
});
