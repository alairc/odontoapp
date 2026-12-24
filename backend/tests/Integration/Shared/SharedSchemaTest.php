<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OdontoApp\Shared\Infrastructure\Queue\FailedJobStore;

mutates(FailedJobStore::class);

/*
 * Schema of the shared kernel (ADR-0001 §2) and the failed jobs table, which
 * lives in it instead of public.
 */

test('ADR-0001: the shared schema is owned by odonto_migrator and usable by odonto_app', function (): void {
    $schema = DB::selectOne(
        "select pg_get_userbyid(nspowner) as owner, has_schema_privilege('odonto_app', oid, 'USAGE') as app_usage,
                has_schema_privilege('odonto_app', oid, 'CREATE') as app_create
           from pg_namespace where nspname = 'shared'"
    );

    expect($schema->owner)->toBe('odonto_migrator')
        ->and($schema->app_usage)->toBeTrue()
        ->and($schema->app_create)->toBeFalse();
});

test('ADR-0001: failed queue jobs are stored in shared.failed_jobs', function (): void {
    $failer = app('queue.failer');
    $uuid = (string) Str::uuid();

    $failer->log('redis', 'events', json_encode(['uuid' => $uuid, 'displayName' => 'TestJob']), new RuntimeException('boom'));

    expect(config('queue.failed.table'))->toBe('shared.failed_jobs')
        ->and($failer->find($uuid)?->queue)->toBe('events')
        ->and(DB::table('shared.failed_jobs')->count())->toBe(1);

    $failer->forget($uuid);

    expect(DB::table('shared.failed_jobs')->count())->toBe(0);
});

test('ADR-0004: odonto_app cannot change a failed job, only log, read and forget it', function (): void {
    $privileges = DB::selectOne(
        "select has_table_privilege('odonto_app', 'shared.failed_jobs', 'UPDATE') as can_update,
                has_table_privilege('odonto_app', 'shared.failed_jobs', 'TRUNCATE') as can_truncate"
    );

    expect($privileges->can_update)->toBeFalse()
        ->and($privileges->can_truncate)->toBeFalse();
});

test('ADR-0004: every shared table with clinic_id has RLS enabled, forced and the tenant_isolation policy', function (): void {
    $tables = collect(DB::select(
        "select c.relname as name, c.relrowsecurity as enabled, c.relforcerowsecurity as forced,
                exists (select 1 from pg_policies p where p.schemaname = 'shared' and p.tablename = c.relname and p.policyname = 'tenant_isolation') as policy
           from pg_class c
           join pg_namespace n on n.oid = c.relnamespace
          where n.nspname = 'shared' and c.relkind = 'r'
            and exists (select 1 from information_schema.columns k where k.table_schema = 'shared' and k.table_name = c.relname and k.column_name = 'clinic_id')
          order by c.relname"
    ));

    expect($tables->pluck('name')->all())->toBe(['audit_log', 'inbox_processed', 'outbox_messages'])
        ->and($tables->every(fn (object $table): bool => $table->enabled && $table->forced && $table->policy))->toBeTrue();
});

test('ADR-0004: odonto_app gets the least privilege on each shared table', function (string $table, array $granted, array $denied): void {
    foreach ($granted as $privilege) {
        expect(DB::scalar('select has_table_privilege(?, ?, ?)', ['odonto_app', "shared.{$table}", $privilege]))->toBeTrue("{$privilege} on {$table}");
    }

    foreach ($denied as $privilege) {
        expect(DB::scalar('select has_table_privilege(?, ?, ?)', ['odonto_app', "shared.{$table}", $privilege]))->toBeFalse("{$privilege} on {$table}");
    }
})->with([
    'outbox' => ['outbox_messages', ['SELECT', 'INSERT'], ['UPDATE', 'DELETE', 'TRUNCATE']],
    'inbox' => ['inbox_processed', ['SELECT', 'INSERT'], ['UPDATE', 'DELETE', 'TRUNCATE']],
    'audit' => ['audit_log', ['SELECT', 'INSERT'], ['UPDATE', 'DELETE', 'TRUNCATE']],
]);

test('ADR-0004: only odonto_system (the relay) marks outbox messages as published', function (): void {
    expect(DB::scalar("select has_table_privilege('odonto_system', 'shared.outbox_messages', 'UPDATE')"))->toBeTrue()
        ->and(DB::scalar("select has_table_privilege('odonto_system', 'shared.outbox_messages', 'DELETE')"))->toBeFalse()
        ->and(DB::scalar("select has_table_privilege('odonto_backoffice', 'shared.outbox_messages', 'SELECT')"))->toBeFalse();
});

test('ADR-0001: queue:failed lists failed jobs newest first, without a database-generated id', function (): void {
    $failer = app('queue.failer');
    $old = (string) Str::uuid();
    $new = (string) Str::uuid();

    $failer->log('redis', 'default', json_encode(['uuid' => $old]), new RuntimeException('primeira'));
    DB::connection('pgsql_migrator')->table('shared.failed_jobs')->where('uuid', $old)->update(['failed_at' => '2026-01-01 00:00:00+00']);
    $failer->log('redis', 'events', json_encode(['uuid' => $new]), new RuntimeException('segunda'));

    expect($failer->ids())->toBe([$new, $old])
        ->and($failer->ids('events'))->toBe([$new])
        ->and(array_map(fn (object $job): string => $job->id, $failer->all()))->toBe([$new, $old])
        ->and(property_exists($failer->all()[0], 'uuid'))->toBeFalse();
});
