<?php

declare(strict_types=1);

use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\PostgresTenantSession;
use OdontoApp\Shared\Infrastructure\Time\TenantClock;

mutates(PostgresTenantSession::class);

/*
 * ADR-0004 §3: the TenantContext writes app.clinic_id on the application
 * connection and clears it at the end; without it, the RLS policies match no row.
 */

function currentClinicSetting(): ?string
{
    return DB::scalar("select current_setting('app.clinic_id', true)");
}

test('ADR-0004: entering a tenant writes app.clinic_id on the connection; leaving empties it', function (): void {
    $tenant = app(TenantContext::class);

    $tenant->enter(new Tenant(new Uuid('01936a00-0000-7000-8000-00000000000a'), new DateTimeZone('America/Sao_Paulo')));

    expect(currentClinicSetting())->toBe('01936a00-0000-7000-8000-00000000000a');

    $tenant->leave();

    expect(currentClinicSetting())->toBe('');
});

test('ADR-0004: the setting survives a rolled-back transaction only if it was made before it', function (): void {
    $tenant = app(TenantContext::class);
    $tenant->enter(new Tenant(new Uuid('01936a00-0000-7000-8000-00000000000a'), new DateTimeZone('America/Sao_Paulo')));

    DB::beginTransaction();
    DB::table('testing.records')->insert(['id' => '01936a00-0000-7000-8000-000000000001', 'label' => 'x']);
    DB::rollBack();

    expect(currentClinicSetting())->toBe('01936a00-0000-7000-8000-00000000000a');

    $tenant->leave();
});

test('ADR-0004: an emptied app.clinic_id matches no row and raises no error (fail closed)', function (): void {
    $tenant = app(TenantContext::class);
    $tenant->enter(new Tenant(new Uuid('01936a00-0000-7000-8000-00000000000a'), new DateTimeZone('America/Sao_Paulo')));
    $tenant->leave();

    expect(currentClinicSetting())->toBe('')
        ->and(DB::table('shared.outbox_messages')->count())->toBe(0)
        ->and(DB::table('shared.audit_log')->count())->toBe(0)
        ->and(DB::table('shared.inbox_processed')->count())->toBe(0);
});

test('ADR-0004: a queue worker leaves the previous job\'s clinic before taking the next one', function (): void {
    $tenant = app(TenantContext::class);
    $tenant->enter(new Tenant(new Uuid('01936a00-0000-7000-8000-00000000000a'), new DateTimeZone('America/Sao_Paulo')));

    event(new Looping('redis', 'default'));

    expect($tenant->isActive())->toBeFalse()
        ->and(currentClinicSetting())->toBe('');
});

test('RN-GER-003: the container binds a single TenantContext and the Clock in the tenant\'s time zone', function (): void {
    $tenant = app(TenantContext::class);

    expect(app(TenantContext::class))->toBe($tenant)
        ->and(app(Clock::class))->toBeInstanceOf(TenantClock::class)
        ->and(app(Clock::class)->timeZone()->getName())->toBe('America/Sao_Paulo');

    $tenant->run(
        new Tenant(new Uuid('01936a00-0000-7000-8000-00000000000a'), new DateTimeZone('America/Manaus')),
        fn () => expect(app(Clock::class)->now()->getTimezone()->getName())->toBe('America/Manaus'),
    );
});

test('ADR-0004: a connection opened after entering the tenant gets app.clinic_id', function (): void {
    $tenant = app(TenantContext::class);
    $tenant->enter(new Tenant(new Uuid('01936a00-0000-7000-8000-00000000000a'), new DateTimeZone('America/Sao_Paulo')));

    DB::purge('pgsql');

    expect(currentClinicSetting())->toBe('01936a00-0000-7000-8000-00000000000a');

    $tenant->leave();
});

test('ADR-0004: a reconnect in the middle of a request writes app.clinic_id again', function (): void {
    $tenant = app(TenantContext::class);
    $tenant->enter(new Tenant(new Uuid('01936a00-0000-7000-8000-00000000000a'), new DateTimeZone('America/Sao_Paulo')));

    DB::reconnect('pgsql');

    expect(currentClinicSetting())->toBe('01936a00-0000-7000-8000-00000000000a');

    $tenant->leave();
});

test('ADR-0004: opening another connection (odonto_system) does not touch the application session', function (): void {
    $tenant = app(TenantContext::class);
    $tenant->enter(new Tenant(new Uuid('01936a00-0000-7000-8000-00000000000a'), new DateTimeZone('America/Sao_Paulo')));
    DB::purge('pgsql_system');

    expect(DB::connection('pgsql_system')->scalar("select current_setting('app.clinic_id', true)"))->toBeNull()
        ->and(currentClinicSetting())->toBe('01936a00-0000-7000-8000-00000000000a');

    $tenant->leave();
});
