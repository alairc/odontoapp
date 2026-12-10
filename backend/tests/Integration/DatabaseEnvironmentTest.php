<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/*
| Checks the PostgreSQL init (docker/postgres/init) that every database suite relies on:
| tests run on odonto_test, as odonto_app, with RLS enforced (ADR-0003, ADR-0004).
*/

it('runs on the odonto_test database', function (): void {
    expect(DB::scalar('select current_database()'))->toBe('odonto_test');
});

it('connects as odonto_app, which is neither superuser nor allowed to bypass RLS', function (): void {
    $role = DB::selectOne(
        'select rolname, rolsuper, rolbypassrls from pg_roles where rolname = current_user'
    );

    expect($role->rolname)->toBe('odonto_app')
        ->and($role->rolsuper)->toBeFalse()
        ->and($role->rolbypassrls)->toBeFalse();
});

it('has the extensions of ADR-0001 installed', function (): void {
    $installed = collect(DB::select('select extname from pg_extension'))->pluck('extname');

    expect($installed)->toContain('citext', 'unaccent', 'pg_trgm');
});

it('has the four database roles of ADR-0004 with the expected RLS bypass', function (): void {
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
