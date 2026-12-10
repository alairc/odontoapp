<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use Tests\Support\Messaging\SomethingHappened;

/*
 * ADR-0001 §5: two relays at the same time never take the same message and never
 * wait for each other (FOR UPDATE SKIP LOCKED). The second relay is played by
 * another odonto_system connection holding a lock inside an open transaction.
 */

beforeEach(function (): void {
    Bus::fake();
    $this->clock = new FrozenClock('2026-03-10 09:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);

    $this->ids = [];
    app(TenantContext::class)->run(
        new Tenant(new Uuid('01936a00-0000-7000-8000-00000000000a'), new DateTimeZone('America/Sao_Paulo')),
        function (): void {
            foreach (range(1, 3) as $i) {
                $event = new SomethingHappened(Uuid::generate($this->clock), $this->clock->now());
                app(TransactionManager::class)->transactional(fn () => app(EventPublisher::class)->publish($event));
                $this->ids[] = $event->eventId()->value;
                $this->clock->advance('PT1S');
            }
        },
    );

    config(['database.connections.pgsql_system_other' => config('database.connections.'.OutboxRelay::CONNECTION)]);
    $this->other = DB::connection('pgsql_system_other');
});

afterEach(function (): void {
    if ($this->other->transactionLevel() > 0) {
        $this->other->rollBack();
    }

    DB::purge('pgsql_system_other');
});

test('ADR-0001: a relay skips the messages another relay has locked, without waiting', function (): void {
    $this->other->beginTransaction();
    $this->other->statement('set local lock_timeout = 2000');
    $locked = $this->other->table('shared.outbox_messages')
        ->orderBy('recorded_at')
        ->limit(1)
        ->lock('for update skip locked')
        ->value('event_id');

    $published = app(OutboxRelay::class)->relay(100);

    $rows = DB::connection(OutboxRelay::CONNECTION)->table('shared.outbox_messages')->get()->keyBy('event_id');

    expect($locked)->toBe($this->ids[0])
        ->and($published)->toBe(2)
        ->and($rows[$this->ids[0]]->published_at)->toBeNull()
        ->and($rows[$this->ids[1]]->published_at)->not->toBeNull()
        ->and($rows[$this->ids[2]]->published_at)->not->toBeNull();
});

test('ADR-0001: a message released by a relay that rolled back is taken by the next run', function (): void {
    $this->other->beginTransaction();
    $this->other->table('shared.outbox_messages')->orderBy('recorded_at')->limit(1)->lock('for update skip locked')->value('event_id');

    app(OutboxRelay::class)->relay(100);
    $this->other->rollBack();

    expect(app(OutboxRelay::class)->relay(100))->toBe(1)
        ->and(DB::connection(OutboxRelay::CONNECTION)->table('shared.outbox_messages')->whereNull('published_at')->count())->toBe(0);
});
