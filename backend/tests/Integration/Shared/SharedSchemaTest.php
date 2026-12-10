<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
