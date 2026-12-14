<?php

declare(strict_types=1);

namespace Tests\Support\Database;

use Illuminate\Database\ConnectionInterface;

/**
 * Reads the PostgreSQL catalog to prove ADR-0004 on every table, whatever module
 * or migration created it (RlsCoverageTest). Messages are in pt-BR: they are what
 * a developer reads when the gate fails.
 */
final class RlsCatalog
{
    public const string POLICY = 'tenant_isolation';

    /**
     * The only accepted USING / WITH CHECK, as PostgreSQL deparses
     * clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid (T-038).
     */
    public const string EXPRESSION = "(clinic_id = (NULLIF(current_setting('app.clinic_id'::text, true), ''::text))::uuid)";

    /** Schemas the backoffice role never reads (ADR-0004 §4, RN-BKO-027, RN-BKO-028). */
    public const array BACKOFFICE_FORBIDDEN_SCHEMAS = ['patients', 'clinical', 'scheduling', 'treatment', 'receivables'];

    /**
     * Every table (or partition) that has a clinic_id column, as "schema.table".
     *
     * @return list<string>
     */
    public static function accountTables(ConnectionInterface $db): array
    {
        return array_map(static fn (object $table): string => "{$table->schema}.{$table->name}", self::tables($db));
    }

    /**
     * What is missing for each account table to be isolated by clinic.
     *
     * @return list<string>
     */
    public static function violations(ConnectionInterface $db): array
    {
        $found = [];

        foreach (self::tables($db) as $table) {
            $name = "{$table->schema}.{$table->name}";

            if ($table->clinic_type !== 'uuid' || ! $table->clinic_not_null) {
                $found[] = "{$name}: clinic_id deve ser uuid not null (é {$table->clinic_type}".($table->clinic_not_null ? ' not null' : '').')';
            }

            if (! $table->enabled) {
                $found[] = "{$name}: RLS não habilitada (ENABLE ROW LEVEL SECURITY)";
            }

            if (! $table->forced) {
                $found[] = "{$name}: RLS não forçada (FORCE ROW LEVEL SECURITY)";
            }

            array_push($found, ...self::policyViolations($db, $name, $table->schema, $table->name, $table->owner));
        }

        return $found;
    }

    /**
     * Every view with a clinic_id column, as "schema.view".
     *
     * @return list<string>
     */
    public static function accountViews(ConnectionInterface $db): array
    {
        return array_map(static fn (object $view): string => "{$view->schema}.{$view->name}", self::views($db));
    }

    /**
     * T-100: a view runs as its owner unless it has security_invoker, so it reads
     * every account (the owner lookup policy). Such a view is only for the
     * backoffice: odonto_app, which serves the clinics, may not read it.
     *
     * @return list<string>
     */
    public static function viewViolations(ConnectionInterface $db): array
    {
        $found = [];

        foreach (self::views($db) as $view) {
            if (! $view->invoker && $view->app_reads) {
                $found[] = "{$view->schema}.{$view->name}: view sem security_invoker legível por odonto_app (atravessa as contas)";
            }
        }

        return $found;
    }

    /**
     * Privileges of odonto_backoffice on the forbidden schemas that exist.
     *
     * @return list<string>
     */
    public static function backofficeGrants(ConnectionInterface $db): array
    {
        $rows = $db->select(
            "select n.nspname as schema, null as name, 'USAGE' as privilege
               from pg_namespace n
              where n.nspname = any(?::text[]) and has_schema_privilege('odonto_backoffice', n.oid, 'USAGE')
             union all
             select n.nspname, c.relname, p.privilege
               from pg_class c
               join pg_namespace n on n.oid = c.relnamespace
              cross join unnest(array['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'TRUNCATE']) as p(privilege)
              where n.nspname = any(?::text[]) and c.relkind in ('r', 'p', 'v', 'm', 'f')
                and has_table_privilege('odonto_backoffice', c.oid, p.privilege)
             order by 1, 2 nulls first, 3",
            array_fill(0, 2, '{'.implode(',', self::BACKOFFICE_FORBIDDEN_SCHEMAS).'}'),
        );

        return array_map(
            static fn (object $row): string => 'odonto_backoffice: '.$row->privilege.' em '.$row->schema.($row->name === null ? '' : '.'.$row->name),
            $rows,
        );
    }

    /**
     * @return list<string>
     */
    private static function policyViolations(ConnectionInterface $db, string $name, string $schema, string $table, string $owner): array
    {
        $policies = $db->select(
            "select policyname as name, permissive, array_to_string(roles, ',') as roles, cmd, qual, with_check
               from pg_policies where schemaname = ? and tablename = ? order by policyname",
            [$schema, $table],
        );

        $found = [];
        $isolation = null;

        foreach ($policies as $policy) {
            if ($policy->name === self::POLICY) {
                $isolation = $policy;
            } elseif ($policy->permissive === 'PERMISSIVE' && ! self::isOwnerLookup($policy, $owner)) {
                // Permissive policies are OR-ed: any other one widens what a clinic sees.
                $found[] = "{$name}: política permissiva extra \"{$policy->name}\" (amplia o acesso; use RESTRICTIVE)";
            }
        }

        if ($isolation === null) {
            return [...$found, "{$name}: sem a política ".self::POLICY];
        }

        $expected = [
            'permissive' => 'PERMISSIVE',
            'roles' => 'public',
            'cmd' => 'ALL',
            'qual' => self::EXPRESSION,
            'with_check' => self::EXPRESSION,
        ];

        foreach ($expected as $field => $value) {
            if ($isolation->{$field} !== $value) {
                $found[] = "{$name}: ".self::POLICY." com {$field} = ".($isolation->{$field} ?? 'null')." (esperado {$value})";
            }
        }

        return $found;
    }

    /**
     * T-069: the table owner may read every row, for the SECURITY DEFINER lookup
     * functions of ADR-0004 §5 (the owner runs them, and FORCE RLS applies to it
     * too). It widens nothing: the owner can already turn RLS off on its table.
     * Only SELECT, only the owner role: any other role or command is reported.
     */
    private static function isOwnerLookup(object $policy, string $owner): bool
    {
        return $policy->cmd === 'SELECT' && $policy->roles === $owner;
    }

    /**
     * @return list<object{schema: string, name: string, invoker: bool, app_reads: bool}>
     */
    private static function views(ConnectionInterface $db): array
    {
        /** @var list<object{schema: string, name: string, invoker: bool, app_reads: bool}> */
        return $db->select(
            "select n.nspname as schema, c.relname as name,
                    coalesce('security_invoker=true' = any(c.reloptions), false) or coalesce('security_invoker=on' = any(c.reloptions), false) as invoker,
                    has_table_privilege('odonto_app', c.oid, 'SELECT') as app_reads
               from pg_class c
               join pg_namespace n on n.oid = c.relnamespace
               join pg_attribute a on a.attrelid = c.oid and a.attname = 'clinic_id' and not a.attisdropped
              where c.relkind in ('v', 'm')
                and n.nspname not in ('pg_catalog', 'information_schema')
                and n.nspname not like 'pg\\_%'
              order by 1, 2"
        );
    }

    /**
     * @return list<object{schema: string, name: string, owner: string, enabled: bool, forced: bool, clinic_type: string, clinic_not_null: bool}>
     */
    private static function tables(ConnectionInterface $db): array
    {
        /** @var list<object{schema: string, name: string, owner: string, enabled: bool, forced: bool, clinic_type: string, clinic_not_null: bool}> */
        return $db->select(
            "select n.nspname as schema, c.relname as name, pg_get_userbyid(c.relowner) as owner, c.relrowsecurity as enabled, c.relforcerowsecurity as forced,
                    format_type(a.atttypid, a.atttypmod) as clinic_type, a.attnotnull as clinic_not_null
               from pg_class c
               join pg_namespace n on n.oid = c.relnamespace
               join pg_attribute a on a.attrelid = c.oid and a.attname = 'clinic_id' and not a.attisdropped
              where c.relkind in ('r', 'p')
                and n.nspname not in ('pg_catalog', 'information_schema')
                and n.nspname not like 'pg\\_%'
              order by 1, 2"
        );
    }
}
