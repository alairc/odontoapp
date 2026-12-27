<?php

declare(strict_types=1);

namespace Tests\Architecture\Support;

/**
 * Detectors of the structural rules (CLAUDE.md, ADR-0001, plano de correções).
 * Each returns the violations found in the given files; [] means compliant.
 * The same detectors run against tests/Architecture/Fixtures, which break every
 * rule on purpose, so a detector that stops detecting fails its own test.
 */
final class Rules
{
    /**
     * The one exception to S-01: the session of the backoffice (ADR-0016 §1)
     * logs in operators, on its own guard, never a user of a clinic.
     */
    public const string BACKOFFICE_SESSION = 'src/Backoffice/Infrastructure/Auth/LaravelOperatorSession.php';

    /** Registers the login page of the panel with Filament's ->login(Page::class): no one is logged in there. */
    public const string BACKOFFICE_PANEL = 'src/Backoffice/Interfaces/Filament/BackofficePanelProvider.php';

    /** S-03: methods whose first argument is SQL, whatever the receiver. */
    /** The only folder that may touch the filesystem layer (ADR-0007, ADR-0017). */
    public const string STORAGE_ADAPTERS = 'src/Shared/Infrastructure/Storage/';

    public const array RAW_SQL_METHODS = [
        'raw', 'selectRaw', 'whereRaw', 'orWhereRaw', 'havingRaw', 'orHavingRaw', 'orderByRaw', 'groupByRaw', 'fromRaw',
        'statement', 'unprepared', 'affectingStatement', 'selectOne', 'selectResultSets', 'scalar',
    ];

    /** S-03: methods that take SQL only on the DB facade (on a builder they take columns or values). */
    public const array RAW_SQL_FACADE_METHODS = ['select', 'insert', 'update', 'delete', 'cursor'];

    /**
     * S-01: no session login outside IdentityAccess.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function sessionLogins(array $files): array
    {
        $scanner = Codebase::scanner();

        return [
            ...$scanner->methodCalls($files, ['login', 'loginUsingId', 'onceUsingId', 'attempt', 'attemptWhen', 'onceBasic']),
            // Generic names (Mockery's once(), Sentry's setUser()): only through the Auth facade.
            ...$scanner->methodCalls($files, ['once', 'setUser'], ['Auth']),
        ];
    }

    /**
     * S-03: raw SQL with a value that is not a constant string, or the PDO handle
     * (which bypasses bindings).
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function rawSqlWithValues(array $files): array
    {
        $scanner = Codebase::scanner();

        return [
            ...$scanner->rawSqlWithNonConstantArgument($files, self::RAW_SQL_METHODS, self::RAW_SQL_FACADE_METHODS),
            ...$scanner->methodCalls($files, ['getPdo', 'getReadPdo']),
            ...$scanner->functionCalls($files, ['pg_query', 'pg_query_params', 'pg_send_query', 'mysqli_query']),
        ];
    }

    /**
     * S-04: nothing writes to public/ and there is no public disk or visibility.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function publicFileWrites(array $files): array
    {
        $scanner = Codebase::scanner();
        $publicDisk = array_filter(
            $scanner->constantFirstArguments($files, ['disk', 'setVisibility']),
            static fn (array $call): bool => $call['value'] === 'public',
        );

        return [
            ...$scanner->functionCalls($files, ['public_path']),
            ...$scanner->methodCalls($files, ['publicPath', 'storePublicly', 'storePubliclyAs']),
            ...array_map(static fn (array $call): string => "{$call['file']}:{$call['line']}  {$call['call']} com 'public'", array_values($publicDisk)),
        ];
    }

    /**
     * S-05: environment read outside config/.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function environmentReads(array $files): array
    {
        $scanner = Codebase::scanner();

        return [
            ...$scanner->functionCalls($files, ['env', 'getenv', 'putenv']),
            ...$scanner->variables($files, ['$_ENV']),
        ];
    }

    /**
     * S-05: secrets written in the code (well-known key formats).
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function secretLiterals(array $files): array
    {
        return Codebase::scanner()->stringsMatching(
            $files,
            '/AKIA[0-9A-Z]{16}|-----BEGIN [A-Z ]*PRIVATE KEY-----|\b(sk|rk)_live_[0-9A-Za-z]{10,}|\bgh[pousr]_[0-9A-Za-z]{30,}|\bxox[abpr]-[0-9A-Za-z-]{10,}|\bAIza[0-9A-Za-z_-]{35}|base64:[A-Za-z0-9+\/]{40,}={0,2}/',
        );
    }

    /**
     * S-05: env() default for a secret (name ending in PASSWORD, SECRET, TOKEN, KEY...)
     * must be empty, never a real value.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function secretDefaults(array $files): array
    {
        return Codebase::scanner()->secretEnvDefaults($files, '/(PASSWORD|PASSPHRASE|SECRET|TOKEN|KEY)$/');
    }

    /**
     * ADR-0004 §4: the cross-account connection (odonto_system, BYPASSRLS), named
     * anywhere. The caller allows config/database.php and the classes listed in
     * config/system-jobs.php.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function systemConnectionUses(array $files): array
    {
        return Codebase::scanner()->stringsMatching($files, '/^pgsql_system$/');
    }

    /**
     * ADR-0007, ADR-0017: Laravel's filesystem, Flysystem and the AWS SDK, by
     * import, qualified name, the Storage facade or the container key. The caller
     * allows only the adapter folder (STORAGE_ADAPTERS).
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function filesystemAccess(array $files): array
    {
        $scanner = Codebase::scanner();
        $qualified = array_filter(
            $scanner->tokensOf($files, [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]),
            static fn (string $finding): bool => preg_match('/  \\\\?(Illuminate\\\\Support\\\\Facades\\\\Storage\\b|Illuminate\\\\(Contracts\\\\)?Filesystem\\\\|League\\\\Flysystem\\\\|Aws\\\\)/', $finding) === 1,
        );

        return [
            ...array_values($qualified),
            // The facade by its short name; a property or method called "storage" is not it.
            ...array_values(array_filter($scanner->tokensOf($files, [], ['Storage']), static fn (string $finding): bool => str_ends_with($finding, '  Storage'))),
            ...$scanner->stringsMatching($files, '/^filesystem(\\.disk|\\.cloud)?$/'),
        ];
    }

    /**
     * Debug calls forgotten in the code.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function debugCalls(array $files): array
    {
        $scanner = Codebase::scanner();

        return [
            ...$scanner->functionCalls($files, ['dd', 'ddd', 'dump', 'var_dump', 'ray', 'xdebug_break', 'phpinfo', 'error_log']),
            ...$scanner->methodCalls($files, ['dd', 'dump', 'ddRawSql', 'dumpRawSql']),
            ...$scanner->tokensOf($files, [T_EXIT]),
        ];
    }

    /**
     * Rule 5: Domain and Application never read the clock themselves; they receive a Clock.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function clockReads(array $files): array
    {
        $scanner = Codebase::scanner();

        return [
            ...$scanner->functionCalls($files, [
                'now', 'today', 'date', 'gmdate', 'idate', 'getdate', 'localtime', 'time', 'microtime', 'hrtime',
                'mktime', 'gmmktime', 'strtotime', 'date_create', 'date_create_immutable', 'uniqid',
                'sleep', 'usleep', 'time_nanosleep', 'time_sleep_until',
            ]),
            // Static only: $clock->now() is the right way; Carbon::now() and Date::today() are not.
            ...$scanner->methodCalls($files, ['now', 'today', 'tomorrow', 'yesterday'], ['*']),
            ...$scanner->currentTimeInstances($files, ['DateTime', 'DateTimeImmutable', 'Carbon', 'CarbonImmutable']),
        ];
    }

    /**
     * D-04: no float in the domain (money is integer cents in Money).
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function floats(array $files): array
    {
        $scanner = Codebase::scanner();

        return [
            ...$scanner->tokensOf($files, [T_DOUBLE_CAST, T_DNUMBER], ['float']),
            ...$scanner->functionCalls($files, ['floatval', 'doubleval']),
        ];
    }

    /**
     * Rule 5 (tests): no test waits for real time.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function sleeps(array $files): array
    {
        return Codebase::scanner()->functionCalls($files, ['sleep', 'usleep', 'time_nanosleep', 'time_sleep_until']);
    }

    /**
     * ADR-0001 §4 and D-04: column types of migrations. Money is bigint cents,
     * instants are timestamptz (a bare `time` of day is fine), IDs are UUIDv7 from the application, enums are text + CHECK,
     * foreign keys name the qualified table explicitly.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function forbiddenColumnTypes(array $files): array
    {
        $scanner = Codebase::scanner();

        return [
            ...$scanner->methodCalls($files, [
                // D-04: money as float/decimal
                'float', 'double', 'decimal', 'unsignedFloat', 'unsignedDouble', 'unsignedDecimal',
                // timestamps without time zone
                'timestamp', 'timestamps', 'nullableTimestamps', 'dateTime', 'softDeletes',
                // database-generated IDs
                'id', 'increments', 'bigIncrements', 'mediumIncrements', 'smallIncrements', 'tinyIncrements', 'foreignId',
                // enums and inferred foreign keys
                'enum', 'constrained', 'foreignIdFor',
            ]),
            ...$scanner->stringsMatching($files, '/\b(real|double\s+precision|float[48]?|numeric|decimal|money|serial|bigserial|smallserial)\b|\btimestamp\b(?!\s+with\s+time\s+zone)|\bgenerated\s+(always|by\s+default)\s+as\s+identity|\bgen_random_uuid\b|\buuid_generate_v[14]\b|\bcreate\s+type\b[^;]*\bas\s+enum\b/i'),
        ];
    }

    /**
     * ADR-0001 §4: a module only touches its own schema. Any "<schema>.<table>"
     * literal naming another known schema is a violation.
     *
     * @param  list<string>  $files
     * @param  list<string>  $knownSchemas
     * @return list<string>
     */
    public static function foreignSchemaReferences(array $files, string $ownSchema, array $knownSchemas): array
    {
        $others = array_values(array_filter($knownSchemas, static fn (string $schema): bool => $schema !== $ownSchema));

        if ($others === []) {
            return [];
        }

        return Codebase::scanner()->stringsMatching($files, '/\b('.implode('|', array_map(preg_quote(...), $others)).')\.[a-z_][a-z0-9_]*/i');
    }

    /**
     * ADR-0001 §4: every table named in the query builder or in Schema:: is qualified
     * with the module schema ("patients.patients"), so the search_path never decides.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function unqualifiedTables(array $files, string $ownSchema, bool $migrations): array
    {
        $scanner = Codebase::scanner();
        $calls = [
            ...$scanner->constantFirstArguments($files, ['table', 'from', 'join', 'leftJoin', 'rightJoin', 'crossJoin', 'joinWhere', 'leftJoinWhere', 'insertUsing']),
            ...$scanner->constantFirstArguments($files, ['create', 'table', 'drop', 'dropIfExists', 'hasTable', 'rename', 'hasColumn', 'hasColumns', 'getColumnListing'], ['Schema']),
            // In migrations, ->on() is the referenced table of a foreign key.
            ...($migrations ? $scanner->constantFirstArguments($files, ['on']) : []),
        ];

        $found = [];
        foreach ($calls as $call) {
            $table = trim(preg_replace('/\s+as\s+.*$/i', '', $call['value']) ?? '');

            if (! str_starts_with($table, $ownSchema.'.')) {
                $found[] = "{$call['file']}:{$call['line']}  {$call['call']} com '{$call['value']}' (esperado '{$ownSchema}.<tabela>')";
            }
        }

        return array_values(array_unique($found));
    }
}
