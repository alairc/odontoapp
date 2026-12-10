<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Application\Tenant\TenantContext;
use OdontoApp\Shared\Application\Tenant\TenantNotResolved;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Tenant\DatabaseTenantContext;
use OdontoApp\Shared\Infrastructure\Time\TenantClock;

/*
 * The TenantContext writes app.clinic_id on the application connection, which the
 * RLS policies read (ADR-0004 §3), and gives the Clock the clinic's time zone
 * (RN-GER-003).
 */

const CLINIC_A = '0193a5b0-0000-7000-8000-00000000000a';
const CLINIC_B = '0193a5b0-0000-7000-8000-00000000000b';

function clinicSetting(): ?string
{
    return DB::scalar("select nullif(current_setting('app.clinic_id', true), '')");
}

function tenant(): DatabaseTenantContext
{
    return app(DatabaseTenantContext::class);
}

test('ADR-0004: the container gives one TenantContext, the database-backed one', function (): void {
    expect(app(TenantContext::class))->toBe(tenant());
});

test('ADR-0004: entering a clinic writes app.clinic_id on the open connection', function (): void {
    DB::scalar('select 1');

    tenant()->enter(new Uuid(CLINIC_A), new DateTimeZone('America/Sao_Paulo'));

    expect(clinicSetting())->toBe(CLINIC_A)
        ->and(tenant()->clinicId()->value)->toBe(CLINIC_A)
        ->and(tenant()->hasClinic())->toBeTrue();
});

test('ADR-0004: a clinic entered before the connection opens is written when it opens', function (): void {
    DB::purge('pgsql');

    tenant()->enter(new Uuid(CLINIC_A), new DateTimeZone('America/Sao_Paulo'));

    expect(DB::getConnections())->not->toHaveKey('pgsql')
        ->and(clinicSetting())->toBe(CLINIC_A);
});

test('ADR-0004: a reconnect writes app.clinic_id again', function (): void {
    tenant()->enter(new Uuid(CLINIC_A), new DateTimeZone('America/Sao_Paulo'));

    DB::reconnect('pgsql');

    expect(clinicSetting())->toBe(CLINIC_A);
});

test('ADR-0004: leaving clears app.clinic_id, so RLS sees no clinic', function (): void {
    tenant()->enter(new Uuid(CLINIC_A), new DateTimeZone('America/Sao_Paulo'));

    tenant()->leave();

    expect(clinicSetting())->toBeNull()
        ->and(tenant()->hasClinic())->toBeFalse();
});

test('ADR-0004: with no clinic, reading the clinic fails closed', function (): void {
    tenant()->clinicId();
})->throws(TenantNotResolved::class);

test('ADR-0004: switching to another clinic without leaving is refused', function (): void {
    tenant()->enter(new Uuid(CLINIC_A), new DateTimeZone('America/Sao_Paulo'));

    try {
        tenant()->enter(new Uuid(CLINIC_B), new DateTimeZone('America/Sao_Paulo'));
    } finally {
        expect(clinicSetting())->toBe(CLINIC_A);
    }
})->throws(LogicException::class);

test('ADR-0004: entering the same clinic again is harmless', function (): void {
    tenant()->enter(new Uuid(CLINIC_A), new DateTimeZone('America/Sao_Paulo'));
    tenant()->enter(new Uuid(CLINIC_A), new DateTimeZone('America/Manaus'));

    expect(clinicSetting())->toBe(CLINIC_A)
        ->and(tenant()->timeZone()->getName())->toBe('America/Manaus');
});

test('ADR-0004: a queued job never inherits the clinic of the previous one', function (): void {
    tenant()->enter(new Uuid(CLINIC_A), new DateTimeZone('America/Manaus'));

    $job = Mockery::mock(Job::class);
    $job->allows('payload')->andReturn([]);

    event(new JobProcessing('redis', $job));

    expect(tenant()->hasClinic())->toBeFalse()
        ->and(clinicSetting())->toBeNull()
        ->and(tenant()->timeZone()->getName())->toBe(Clock::DEFAULT_TIME_ZONE);
});

test('RN-GER-003: the bound Clock reads in the default time zone when there is no clinic', function (): void {
    $clock = app(Clock::class);

    expect($clock)->toBeInstanceOf(TenantClock::class)
        ->and($clock->timeZone()->getName())->toBe('America/Sao_Paulo')
        ->and($clock->now()->getTimezone()->getName())->toBe('America/Sao_Paulo');
});

test('RN-GER-003: the bound Clock follows the clinic time zone, even if built before the clinic was entered', function (): void {
    $clock = app(Clock::class);

    tenant()->enter(new Uuid(CLINIC_A), new DateTimeZone('America/Manaus'));

    expect($clock->timeZone()->getName())->toBe('America/Manaus')
        ->and($clock->now()->getTimezone()->getName())->toBe('America/Manaus')
        ->and($clock->today()->format('H:i:s'))->toBe('00:00:00')
        ->and($clock->today()->getTimezone()->getName())->toBe('America/Manaus')
        ->and($clock->inTimeZone(new DateTimeZone('UTC'))->timeZone()->getName())->toBe('UTC');
});
