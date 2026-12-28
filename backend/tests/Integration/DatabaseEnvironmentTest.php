<?php

declare(strict_types=1);

use App\Modules\ModuleRegistry;
use Illuminate\Support\Facades\DB;
use Tests\Support\Database\TestDatabase;

/*
| Checks the PostgreSQL init (docker/postgres/init) that every database suite relies on:
| tests run on odonto_test, as odonto_app, with RLS enforced (ADR-0003, ADR-0004).
*/

test('ADR-0003: database suites run on the odonto_test database', function (): void {
    expect(DB::scalar('select current_database()'))->toBe(TestDatabase::name(getenv('TEST_TOKEN')))
        ->toStartWith('odonto_test');
});

test('ADR-0004: tests connect as odonto_app, which is neither superuser nor allowed to bypass RLS', function (): void {
    $role = DB::selectOne(
        'select rolname, rolsuper, rolbypassrls from pg_roles where rolname = current_user'
    );

    expect($role->rolname)->toBe('odonto_app')
        ->and($role->rolsuper)->toBeFalse()
        ->and($role->rolbypassrls)->toBeFalse();
});

test('ADR-0001: the citext, unaccent and pg_trgm extensions are installed', function (): void {
    $installed = collect(DB::select('select extname from pg_extension'))->pluck('extname');

    expect($installed)->toContain('citext', 'unaccent', 'pg_trgm');
});

test('ADR-0004: the four database roles exist and only odonto_system bypasses RLS', function (): void {
    $roles = collect(DB::select(
        "select rolname, rolbypassrls, rolsuper from pg_roles where rolname like 'odonto\\_%' order by rolname"
    ))->keyBy('rolname');

    expect($roles->keys()->all())->toBe(['odonto_app', 'odonto_backoffice', 'odonto_migrator', 'odonto_system'])
        ->and($roles['odonto_system']->rolbypassrls)->toBeTrue()
        ->and($roles['odonto_app']->rolbypassrls)->toBeFalse()
        ->and($roles['odonto_backoffice']->rolbypassrls)->toBeFalse()
        ->and($roles['odonto_migrator']->rolbypassrls)->toBeFalse()
        ->and($roles->every(fn (object $role): bool => $role->rolsuper === false))->toBeTrue();
});

test('ADR-0001: the connection search_path comes from config/modules.php', function (): void {
    $expected = app(ModuleRegistry::class)->searchPath();

    expect(DB::scalar('show search_path'))->toBe(str_replace(',', ', ', $expected));
});
