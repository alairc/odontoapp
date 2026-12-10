<?php

declare(strict_types=1);

use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/*
 * S-02 (legacy): one forgotten filter exposed another clinic's records. Here the
 * database itself isolates them (ADR-0004 §3, Conformidade): with app.clinic_id
 * of clinic A, rows of clinic B are neither read nor written, and without a
 * clinic nothing is. Every query below runs as odonto_app and, on purpose,
 * never filters by clinic_id: only the RLS policy of testing.tenant_records does.
 */

const ISOLATED_CLINIC_A = '01936a00-0000-7000-8000-0000000000a1';
const ISOLATED_CLINIC_B = '01936a00-0000-7000-8000-0000000000b1';
const RECORD_OF_A = '01936a00-0000-7000-8000-00000000a001';
const RECORD_OF_B = '01936a00-0000-7000-8000-00000000b001';

function asClinic(string $clinicId, callable $work): mixed
{
    return app(TenantContext::class)->run(
        new Tenant(new Uuid($clinicId), new DateTimeZone('America/Sao_Paulo')),
        $work,
    );
}

function tenantRecords(): Builder
{
    return DB::table('testing.tenant_records');
}

beforeEach(function (): void {
    asClinic(ISOLATED_CLINIC_A, fn () => tenantRecords()->insert(['id' => RECORD_OF_A, 'clinic_id' => ISOLATED_CLINIC_A, 'label' => 'ficha da clínica A']));
    asClinic(ISOLATED_CLINIC_B, fn () => tenantRecords()->insert(['id' => RECORD_OF_B, 'clinic_id' => ISOLATED_CLINIC_B, 'label' => 'ficha da clínica B']));
});

test('ADR-0004: these tests run as odonto_app, and FORCE makes even the table owner see no row without a clinic', function (): void {
    expect(DB::scalar('select current_user'))->toBe('odonto_app')
        ->and(DB::scalar("select rolbypassrls from pg_roles where rolname = 'odonto_app'"))->toBeFalse()
        ->and(DB::connection('pgsql_migrator')->table('testing.tenant_records')->count())->toBe(0);
});

test('S-02: inside clinic A, the rows of clinic B are not read, not even by id', function (): void {
    $seen = asClinic(ISOLATED_CLINIC_A, fn (): array => [
        'all' => tenantRecords()->pluck('id')->all(),
        'by_id' => tenantRecords()->where('id', RECORD_OF_B)->first(),
        'count' => tenantRecords()->count(),
    ]);

    expect($seen)->toBe(['all' => [RECORD_OF_A], 'by_id' => null, 'count' => 1]);
});

test('S-02: inside clinic A, updating or deleting a row of clinic B changes nothing', function (): void {
    $changed = asClinic(ISOLATED_CLINIC_A, fn (): array => [
        'updated' => tenantRecords()->where('id', RECORD_OF_B)->update(['label' => 'alterada por A']),
        'deleted' => tenantRecords()->where('id', RECORD_OF_B)->delete(),
        'updated_all' => tenantRecords()->update(['label' => 'todas']),
    ]);

    expect($changed)->toBe(['updated' => 0, 'deleted' => 0, 'updated_all' => 1])
        ->and(asClinic(ISOLATED_CLINIC_B, fn () => tenantRecords()->where('id', RECORD_OF_B)->value('label')))->toBe('ficha da clínica B');
});

test('S-02: inside clinic A, inserting a row for clinic B fails the WITH CHECK', function (): void {
    asClinic(ISOLATED_CLINIC_A, fn () => tenantRecords()->insert([
        'id' => '01936a00-0000-7000-8000-00000000a002', 'clinic_id' => ISOLATED_CLINIC_B, 'label' => 'intrusa',
    ]));
})->throws(QueryException::class, 'new row violates row-level security policy for table "tenant_records"');

test('S-02: inside clinic A, moving a row of clinic A to clinic B fails the WITH CHECK', function (): void {
    asClinic(ISOLATED_CLINIC_A, fn () => tenantRecords()->where('id', RECORD_OF_A)->update(['clinic_id' => ISOLATED_CLINIC_B]));
})->throws(QueryException::class, 'new row violates row-level security policy for table "tenant_records"');

test('S-02: without a clinic on the connection, no row is read and inserting fails (fail closed)', function (): void {
    expect(DB::scalar("select current_setting('app.clinic_id', true)"))->toBe('')
        ->and(tenantRecords()->count())->toBe(0)
        ->and(tenantRecords()->where('id', RECORD_OF_A)->update(['label' => 'x']))->toBe(0)
        ->and(tenantRecords()->delete())->toBe(0);

    tenantRecords()->insert(['id' => '01936a00-0000-7000-8000-00000000a003', 'clinic_id' => ISOLATED_CLINIC_A, 'label' => 'sem clínica']);
})->throws(QueryException::class, 'new row violates row-level security policy for table "tenant_records"');

test('S-02: a brand-new connection, where app.clinic_id never existed, reads no row', function (): void {
    DB::purge('pgsql');

    expect(DB::scalar("select current_setting('app.clinic_id', true)"))->toBeNull()
        ->and(tenantRecords()->count())->toBe(0);
});

test('S-02: odonto_app cannot switch RLS off, neither on the table nor for its session', function (): void {
    $attempts = [
        'alter table testing.tenant_records disable row level security',
        'alter table testing.tenant_records no force row level security',
        'drop policy tenant_isolation on testing.tenant_records',
    ];

    foreach ($attempts as $statement) {
        expect(fn () => DB::statement($statement))->toThrow(QueryException::class, 'Insufficient privilege: 7 ERROR:  must be owner of');
    }

    DB::statement('set row_security = off');

    try {
        expect(fn () => tenantRecords()->count())->toThrow(QueryException::class, 'query would be affected by row-level security policy');
    } finally {
        DB::statement('reset row_security');
    }
});
