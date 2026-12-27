<?php

declare(strict_types=1);

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Tests\Support\Database\RlsCatalog;
use Tests\TestCase;

/*
 * ADR-0004, Conformidade: the PostgreSQL catalog, not a list kept by hand, says
 * which tables belong to an account. Every table with clinic_id, in any schema,
 * has RLS enabled and forced and the tenant_isolation policy in its only form
 * (T-038). The self-tests create broken tables in a transaction that is rolled
 * back, so the detector is proven to see each defect.
 */

/**
 * @param  callable(ConnectionInterface): mixed  $work
 */
function withScratchTables(callable $work): mixed
{
    $db = DB::connection(TestCase::MIGRATOR);
    $db->beginTransaction();

    try {
        return $work($db);
    } finally {
        $db->rollBack();
    }
}

/**
 * @return list<string>
 */
function violationsOf(ConnectionInterface $db, string $table): array
{
    return array_values(array_filter(
        RlsCatalog::violations($db),
        static fn (string $violation): bool => str_starts_with($violation, "testing.{$table}:"),
    ));
}

const RLS_USING = "using (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)";
const RLS_ISOLATION = RLS_USING." with check (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)";

test('ADR-0004: every table with clinic_id has RLS enabled, forced and the tenant_isolation policy', function (): void {
    $db = DB::connection(TestCase::MIGRATOR);

    expect(RlsCatalog::accountTables($db))->toContain(
        'identity.invitations',
        'identity.user_permissions',
        'identity.users',
        'shared.audit_log',
        'shared.inbox_processed',
        'shared.outbox_messages',
        'testing.tenant_records',
    )->and(RlsCatalog::violations($db))->toBe([]);
});

test('ADR-0004: the catalog check accepts the example table and reports nothing for it', function (): void {
    expect(violationsOf(DB::connection(TestCase::MIGRATOR), 'tenant_records'))->toBe([]);
});

test('ADR-0004: a table with clinic_id and no RLS at all is reported (self-test)', function (): void {
    $found = withScratchTables(function (ConnectionInterface $db): array {
        $db->statement('create table testing.rls_off (id uuid primary key, clinic_id uuid not null)');

        return violationsOf($db, 'rls_off');
    });

    expect($found)->toBe([
        'testing.rls_off: RLS não habilitada (ENABLE ROW LEVEL SECURITY)',
        'testing.rls_off: RLS não forçada (FORCE ROW LEVEL SECURITY)',
        'testing.rls_off: sem a política tenant_isolation',
    ]);
});

test('ADR-0004: RLS enabled but not forced is reported, since the owner would bypass it (self-test)', function (): void {
    $found = withScratchTables(function (ConnectionInterface $db): array {
        $db->statement('create table testing.rls_not_forced (clinic_id uuid not null)');
        $db->statement('alter table testing.rls_not_forced enable row level security');
        $db->statement('create policy tenant_isolation on testing.rls_not_forced '.RLS_ISOLATION);

        return violationsOf($db, 'rls_not_forced');
    });

    expect($found)->toBe(['testing.rls_not_forced: RLS não forçada (FORCE ROW LEVEL SECURITY)']);
});

test('ADR-0004: clinic_id must be uuid not null (self-test)', function (): void {
    $found = withScratchTables(function (ConnectionInterface $db): array {
        foreach (['rls_nullable' => 'uuid', 'rls_text' => 'text not null'] as $table => $type) {
            $db->statement("create table testing.{$table} (clinic_id {$type})");
            $db->statement("alter table testing.{$table} enable row level security");
            $db->statement("alter table testing.{$table} force row level security");
            $db->statement("create policy tenant_isolation on testing.{$table} ".str_replace('::uuid', '::'.strtok($type, ' '), RLS_ISOLATION));
        }

        return [...violationsOf($db, 'rls_nullable'), ...violationsOf($db, 'rls_text')];
    });

    expect($found)->toBe([
        'testing.rls_nullable: clinic_id deve ser uuid not null (é uuid)',
        'testing.rls_text: clinic_id deve ser uuid not null (é text not null)',
        "testing.rls_text: tenant_isolation com qual = (clinic_id = NULLIF(current_setting('app.clinic_id'::text, true), ''::text)) (esperado ".RlsCatalog::EXPRESSION.')',
        "testing.rls_text: tenant_isolation com with_check = (clinic_id = NULLIF(current_setting('app.clinic_id'::text, true), ''::text)) (esperado ".RlsCatalog::EXPRESSION.')',
    ]);
});

test('ADR-0004: a policy with another expression, command or role is reported (self-test)', function (): void {
    $found = withScratchTables(function (ConnectionInterface $db): array {
        $policies = [
            'rls_true' => 'using (true) with check (true)',
            'rls_select' => 'for select to odonto_app '.RLS_USING,
            'rls_no_check' => RLS_USING,
        ];

        foreach ($policies as $table => $policy) {
            $db->statement("create table testing.{$table} (clinic_id uuid not null)");
            $db->statement("alter table testing.{$table} enable row level security");
            $db->statement("alter table testing.{$table} force row level security");
            $db->statement("create policy tenant_isolation on testing.{$table} {$policy}");
        }

        return [...violationsOf($db, 'rls_true'), ...violationsOf($db, 'rls_select'), ...violationsOf($db, 'rls_no_check')];
    });

    $expected = RlsCatalog::EXPRESSION;

    expect($found)->toBe([
        "testing.rls_true: tenant_isolation com qual = true (esperado {$expected})",
        "testing.rls_true: tenant_isolation com with_check = true (esperado {$expected})",
        'testing.rls_select: tenant_isolation com roles = odonto_app (esperado public)',
        'testing.rls_select: tenant_isolation com cmd = SELECT (esperado ALL)',
        "testing.rls_select: tenant_isolation com with_check = null (esperado {$expected})",
        "testing.rls_no_check: tenant_isolation com with_check = null (esperado {$expected})",
    ]);
});

test('T-038: the policy without nullif (an error after the clinic is cleared) is reported (self-test)', function (): void {
    $found = withScratchTables(function (ConnectionInterface $db): array {
        $db->statement('create table testing.rls_no_nullif (clinic_id uuid not null)');
        $db->statement('alter table testing.rls_no_nullif enable row level security');
        $db->statement('alter table testing.rls_no_nullif force row level security');
        $db->statement("create policy tenant_isolation on testing.rls_no_nullif
            using (clinic_id = current_setting('app.clinic_id', true)::uuid)
            with check (clinic_id = current_setting('app.clinic_id', true)::uuid)");

        return violationsOf($db, 'rls_no_nullif');
    });

    expect($found)->toHaveCount(2)
        ->and($found[0])->toStartWith("testing.rls_no_nullif: tenant_isolation com qual = (clinic_id = (current_setting('app.clinic_id'::text, true))::uuid)");
});

test('ADR-0004: an extra permissive policy is reported, because it widens what a clinic sees (self-test)', function (): void {
    $found = withScratchTables(function (ConnectionInterface $db): array {
        $db->statement('create table testing.rls_extra (clinic_id uuid not null)');
        $db->statement('alter table testing.rls_extra enable row level security');
        $db->statement('alter table testing.rls_extra force row level security');
        $db->statement('create policy tenant_isolation on testing.rls_extra '.RLS_ISOLATION);
        $db->statement('create policy everyone on testing.rls_extra for select using (true)');
        $db->statement('create policy only_recent on testing.rls_extra as restrictive for select using (true)');

        return violationsOf($db, 'rls_extra');
    });

    expect($found)->toBe(['testing.rls_extra: política permissiva extra "everyone" (amplia o acesso; use RESTRICTIVE)']);
});

test('T-069: a SELECT policy for the table owner only (SECURITY DEFINER lookups) is accepted; for another role or command it is reported (self-test)', function (): void {
    $found = withScratchTables(function (ConnectionInterface $db): array {
        $db->statement('create table testing.rls_lookup (clinic_id uuid not null)');
        $db->statement('alter table testing.rls_lookup enable row level security');
        $db->statement('alter table testing.rls_lookup force row level security');
        $db->statement('create policy tenant_isolation on testing.rls_lookup '.RLS_ISOLATION);
        $db->statement('create policy owner_lookup on testing.rls_lookup for select to current_user using (true)');
        $db->statement('create policy app_lookup on testing.rls_lookup for select to odonto_app using (true)');
        $db->statement('create policy owner_writes on testing.rls_lookup for update to current_user using (true)');

        return violationsOf($db, 'rls_lookup');
    });

    expect($found)->toBe([
        'testing.rls_lookup: política permissiva extra "app_lookup" (amplia o acesso; use RESTRICTIVE)',
        'testing.rls_lookup: política permissiva extra "owner_writes" (amplia o acesso; use RESTRICTIVE)',
    ]);
});

test('ADR-0004: partitions are checked like tables (self-test)', function (): void {
    $found = withScratchTables(function (ConnectionInterface $db): array {
        $db->statement('create table testing.rls_parted (clinic_id uuid not null, day date not null) partition by range (day)');
        $db->statement("create table testing.rls_parted_2026 partition of testing.rls_parted for values from ('2026-01-01') to ('2027-01-01')");

        return array_map(
            static fn (string $violation): string => strstr($violation, ':', true),
            [...violationsOf($db, 'rls_parted'), ...violationsOf($db, 'rls_parted_2026')],
        );
    });

    expect(array_values(array_unique($found)))->toBe(['testing.rls_parted', 'testing.rls_parted_2026']);
});

test('ADR-0004: odonto_backoffice has no privilege on patients, clinical, scheduling, treatment or receivables', function (): void {
    expect(RlsCatalog::backofficeGrants(DB::connection(TestCase::MIGRATOR)))->toBe([]);
});

test('ADR-0004: a grant to odonto_backoffice on a clinical schema is reported (self-test)', function (): void {
    $found = withScratchTables(function (ConnectionInterface $db): array {
        $db->statement('create schema if not exists clinical');
        $db->statement('create table clinical.records (clinic_id uuid not null)');
        $db->statement('create table clinical.hidden (clinic_id uuid not null)');
        $db->statement('grant usage on schema clinical to odonto_backoffice');
        $db->statement('grant select, update on clinical.records to odonto_backoffice');

        return RlsCatalog::backofficeGrants($db);
    });

    expect($found)->toBe([
        'odonto_backoffice: USAGE em clinical',
        'odonto_backoffice: SELECT em clinical.records',
        'odonto_backoffice: UPDATE em clinical.records',
    ]);
});

test('T-100: the views that cross accounts are only for odonto_backoffice; odonto_app reads none of them', function (): void {
    $db = DB::connection(TestCase::MIGRATOR);

    expect(RlsCatalog::accountViews($db))->toContain('clinics.backoffice_accounts', 'identity.backoffice_account_members')
        ->and(RlsCatalog::viewViolations($db))->toBe([])
        ->and($db->scalar("select has_table_privilege('odonto_backoffice', 'clinics.backoffice_accounts', 'SELECT')"))->toBeTrue()
        ->and($db->scalar("select has_table_privilege('odonto_backoffice', 'identity.backoffice_account_members', 'SELECT')"))->toBeTrue();
});

test('T-100: a view of an owner readable by odonto_app is reported; with security_invoker it is not (self-test)', function (): void {
    $found = withScratchTables(function (ConnectionInterface $db): array {
        $db->statement('create view testing.all_records as select clinic_id from testing.tenant_records');
        $db->statement('grant select on testing.all_records to odonto_app');
        $db->statement('create view testing.own_records with (security_invoker = true) as select clinic_id from testing.tenant_records');
        $db->statement('grant select on testing.own_records to odonto_app');
        $db->statement('create view testing.backoffice_records as select clinic_id from testing.tenant_records');
        $db->statement('revoke all on testing.backoffice_records from public');

        return array_values(array_filter(RlsCatalog::viewViolations($db), static fn (string $violation): bool => str_starts_with($violation, 'testing.')));
    });

    expect($found)->toBe(['testing.all_records: view sem security_invoker legível por odonto_app (atravessa as contas)']);
});
