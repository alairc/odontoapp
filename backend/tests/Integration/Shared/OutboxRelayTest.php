<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Context\CorrelationId;
use OdontoApp\Shared\Infrastructure\Messaging\DeliverIntegrationEvent;
use OdontoApp\Shared\Infrastructure\Messaging\EventSubscriptions;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use OdontoApp\Shared\Infrastructure\Messaging\RelayOutboxCommand;
use Tests\Support\Messaging\AddingConsumer;
use Tests\Support\Messaging\SomethingHappened;

mutates(OutboxRelay::class, DeliverIntegrationEvent::class, RelayOutboxCommand::class);

/*
 * ADR-0001 §5: outbox → queue → idempotent consumer. Tests use the sync queue,
 * so each dispatched job runs at once, as a worker would.
 */

const RELAY_CLINIC_A = '01936a00-0000-7000-8000-00000000000a';
const RELAY_CLINIC_B = '01936a00-0000-7000-8000-00000000000b';

beforeEach(function (): void {
    AddingConsumer::reset();
    $this->clock = new FrozenClock('2026-03-10 09:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    app(EventSubscriptions::class)->subscribe(SomethingHappened::NAME, AddingConsumer::class);
});

/** Publishes one event as a request of the given clinic would, and returns its ID. */
function publishFor(string $clinicId, string $timeZone, int $amount = 1, ?string $correlationId = null): string
{
    $clock = app(Clock::class);
    $event = new SomethingHappened(Uuid::generate($clock), $clock->now(), 'default', $amount);

    if ($correlationId !== null) {
        app(CorrelationId::class)->use($correlationId);
    }

    app(TenantContext::class)->run(
        new Tenant(new Uuid($clinicId), new DateTimeZone($timeZone)),
        fn () => app(TransactionManager::class)->transactional(fn () => app(EventPublisher::class)->publish($event)),
    );

    return $event->eventId()->value;
}

/** Reads the outbox as the relay does (odonto_system), outside any tenant. */
function outboxRows(): Collection
{
    return DB::connection(OutboxRelay::CONNECTION)->table('shared.outbox_messages')->orderBy('recorded_at')->orderBy('event_id')->get();
}

test('ADR-0001: the relay delivers each message to its consumers and marks it published', function (): void {
    $eventId = publishFor(RELAY_CLINIC_A, 'America/Manaus', 4);
    $this->clock->advance('PT2S');

    $published = app(OutboxRelay::class)->relay(100);

    expect($published)->toBe(1)
        ->and(outboxRows()->firstWhere('event_id', $eventId)->published_at)->not->toBeNull()
        ->and(collect(AddingConsumer::$runs)->pluck('clinic')->all())->toBe([RELAY_CLINIC_A]);

    app(TenantContext::class)->run(
        new Tenant(new Uuid(RELAY_CLINIC_A), new DateTimeZone('America/Manaus')),
        fn () => expect(AddingConsumer::total())->toBe(4),
    );
});

test('ADR-0004: the relay reads every clinic\'s outbox and each consumer runs in the event\'s clinic', function (): void {
    publishFor(RELAY_CLINIC_A, 'America/Sao_Paulo', 1);
    publishFor(RELAY_CLINIC_B, 'America/Manaus', 10);

    expect(app(OutboxRelay::class)->relay(100))->toBe(2);

    expect(collect(AddingConsumer::$runs)->pluck('clinic')->sort()->values()->all())->toBe([RELAY_CLINIC_A, RELAY_CLINIC_B])
        ->and(app(TenantContext::class)->isActive())->toBeFalse();

    // Each clinic sees only its own side effect and inbox (RLS on the inbox).
    app(TenantContext::class)->run(new Tenant(new Uuid(RELAY_CLINIC_B), new DateTimeZone('America/Manaus')), function (): void {
        expect(DB::table('shared.inbox_processed')->count())->toBe(1)
            ->and(DB::table('shared.inbox_processed')->value('clinic_id'))->toBe(RELAY_CLINIC_B);
    });
});

test('ADR-0001: a published message is not delivered again by the next run', function (): void {
    publishFor(RELAY_CLINIC_A, 'America/Sao_Paulo', 3);

    app(OutboxRelay::class)->relay(100);
    $second = app(OutboxRelay::class)->relay(100);

    expect($second)->toBe(0)
        ->and(AddingConsumer::$runs)->toHaveCount(1);
});

test('ADR-0001: a message delivered twice (relay crashed before marking it) changes nothing the second time', function (): void {
    $eventId = publishFor(RELAY_CLINIC_A, 'America/Sao_Paulo', 3);

    app(OutboxRelay::class)->relay(100);
    DB::connection(OutboxRelay::CONNECTION)->table('shared.outbox_messages')->where('event_id', $eventId)->update(['published_at' => null]);
    app(OutboxRelay::class)->relay(100);

    app(TenantContext::class)->run(
        new Tenant(new Uuid(RELAY_CLINIC_A), new DateTimeZone('America/Sao_Paulo')),
        fn () => expect(AddingConsumer::total())->toBe(3)->and(DB::table('shared.inbox_processed')->count())->toBe(1),
    );
});

test('ADR-0001: the relay respects the batch size and the order of recording', function (): void {
    $first = publishFor(RELAY_CLINIC_A, 'America/Sao_Paulo');
    $this->clock->advance('PT1S');
    $second = publishFor(RELAY_CLINIC_A, 'America/Sao_Paulo');
    $this->clock->advance('PT1S');
    $third = publishFor(RELAY_CLINIC_A, 'America/Sao_Paulo');

    expect(app(OutboxRelay::class)->relay(2))->toBe(2);

    $rows = outboxRows()->keyBy('event_id');

    expect($rows[$first]->published_at)->not->toBeNull()
        ->and($rows[$second]->published_at)->not->toBeNull()
        ->and($rows[$third]->published_at)->toBeNull()
        ->and(app(OutboxRelay::class)->relay(2))->toBe(1);
});

test('ADR-0001: a message nobody consumes is still marked published', function (): void {
    Bus::fake();
    $this->app->forgetInstance(EventSubscriptions::class);
    $this->app->forgetInstance(OutboxRelay::class);

    publishFor(RELAY_CLINIC_A, 'America/Sao_Paulo');

    expect(app(OutboxRelay::class)->relay(100))->toBe(1)
        ->and(outboxRows()->first()->published_at)->not->toBeNull();

    Bus::assertNothingDispatched();
});

test('ADR-0002: the delivery job carries the correlation ID of the request that published the event', function (): void {
    Bus::fake();
    publishFor(RELAY_CLINIC_A, 'America/Manaus', 7, '0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b');
    app(CorrelationId::class)->use(null);

    app(OutboxRelay::class)->relay(100);

    Bus::assertDispatched(DeliverIntegrationEvent::class, function (DeliverIntegrationEvent $job): bool {
        return $job->correlationId === '0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b'
            && $job->clinicId === RELAY_CLINIC_A
            && $job->timeZone === 'America/Manaus'
            && $job->eventName === SomethingHappened::NAME
            && $job->payload === ['note' => 'ação concluída', 'amount' => 7, 'counter' => 'default']
            && $job->consumer === AddingConsumer::class
            && str_starts_with($job->occurredAt, '2026-03-10 12:00:00');
    });
});

test('ADR-0002: the consumer runs under the correlation ID of the event', function (): void {
    publishFor(RELAY_CLINIC_A, 'America/Sao_Paulo', 1, '0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b');
    app(CorrelationId::class)->use(null);

    app(OutboxRelay::class)->relay(100);

    expect(AddingConsumer::$runs[0]['correlation'])->toBe('0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b')
        ->and(app(CorrelationId::class)->current())->toBe('0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b');
});

test('ADR-0001: a job naming a class that is not a consumer fails without touching the inbox', function (): void {
    $job = new DeliverIntegrationEvent(
        '01936a00-0000-7000-8000-000000000001',
        SomethingHappened::NAME,
        RELAY_CLINIC_A,
        'America/Sao_Paulo',
        '2026-03-10 12:00:00+00',
        [],
        null,
        stdClass::class,
    );

    expect(fn () => app()->call([$job, 'handle']))->toThrow(LogicException::class, 'not an integration event consumer')
        ->and(app(TenantContext::class)->isActive())->toBeFalse();
});

test('ADR-0001: outbox:relay empties the outbox in batches', function (): void {
    foreach (range(1, 5) as $i) {
        publishFor(RELAY_CLINIC_A, 'America/Sao_Paulo');
        $this->clock->advance('PT1S');
    }

    $this->artisan('outbox:relay', ['--batch' => 2])
        ->expectsOutputToContain('outbox:relay: 5 mensagem(ns) publicada(s).')
        ->assertSuccessful();

    expect(outboxRows()->whereNull('published_at'))->toHaveCount(0)
        ->and(AddingConsumer::$runs)->toHaveCount(5);
});

test('ADR-0001: outbox:relay with an empty outbox publishes nothing', function (): void {
    $this->artisan('outbox:relay')
        ->expectsOutputToContain('outbox:relay: 0 mensagem(ns) publicada(s).')
        ->assertSuccessful();
});

test('ADR-0001: outbox:relay with a batch below 1 still empties the outbox, one message at a time', function (): void {
    foreach (range(1, 3) as $i) {
        publishFor(RELAY_CLINIC_A, 'America/Sao_Paulo');
        $this->clock->advance('PT1S');
    }

    $this->artisan('outbox:relay', ['--batch' => 0])
        ->expectsOutputToContain('outbox:relay: 3 mensagem(ns) publicada(s).')
        ->assertSuccessful();
});

test('ADR-0002: a delivery job adopts the correlation ID it carries, whatever the worker had before', function (): void {
    app(CorrelationId::class)->use('11111111-1111-4111-8111-111111111111');
    $job = new DeliverIntegrationEvent(
        '01936a00-0000-7000-8000-000000000001',
        SomethingHappened::NAME,
        RELAY_CLINIC_A,
        'America/Sao_Paulo',
        '2026-03-10 12:00:00+00',
        ['counter' => 'default', 'amount' => 1],
        '0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b',
        AddingConsumer::class,
    );

    app()->call([$job, 'handle']);

    expect(AddingConsumer::$runs)->toBe([['clinic' => RELAY_CLINIC_A, 'correlation' => '0e5b1f9a-3c1d-4f7e-9a2b-1c2d3e4f5a6b']]);
});
