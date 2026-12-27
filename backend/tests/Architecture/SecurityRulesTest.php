<?php

declare(strict_types=1);

use Tests\Architecture\Support\Codebase;
use Tests\Architecture\Support\Rules;

/*
 * Structural rules born from the legacy failures (problemas conhecidos, §1).
 * They scan every application file, including the ones without classes
 * (routes, config, migrations), which arch() alone does not see.
 */

test('S-01: no code outside IdentityAccess logs a user in (Auth::login*, loginUsingId)', function (): void {
    $files = array_values(array_filter(
        Codebase::applicationCode(),
        static fn (string $file): bool => ! str_starts_with($file, 'src/IdentityAccess/') && ! in_array($file, [Rules::BACKOFFICE_SESSION, Rules::BACKOFFICE_PANEL], true),
    ));

    expect(Rules::sessionLogins($files))->toBe([]);
});

test('S-01: the backoffice session logs in only on its own guard, once, without loginUsingId (ADR-0016)', function (): void {
    $source = (string) file_get_contents(Codebase::root().'/'.Rules::BACKOFFICE_SESSION);

    expect(Rules::sessionLogins([Rules::BACKOFFICE_SESSION]))->toHaveCount(1)
        ->and($source)->toContain("public const string GUARD = 'backoffice';")
        // Every guard named in the file is GUARD ($this->guard() takes no name).
        ->and(preg_match_all('/->guard\((?!\))/', $source))->toBe(substr_count($source, '->guard(self::GUARD)'))
        ->and($source)->not->toContain('loginUsingId')
        ->and($source)->not->toContain("'web'");
});

test('S-01: the backoffice panel only registers its login page, logging no one in (ADR-0016)', function (): void {
    $source = (string) file_get_contents(Codebase::root().'/'.Rules::BACKOFFICE_PANEL);

    expect(Rules::sessionLogins([Rules::BACKOFFICE_PANEL]))->toHaveCount(1)
        ->and($source)->toContain('->login(OperatorLogin::class)');
});

test('S-03: no raw SQL with an interpolated or concatenated value; only bindings', function (): void {
    expect(Rules::rawSqlWithValues(Codebase::applicationCode()))->toBe([]);
});

test('S-04: nothing writes to public/ (public_path, public disk or visibility)', function (): void {
    expect(Rules::publicFileWrites(Codebase::applicationCode()))->toBe([]);
});

test('S-05: env() and getenv() are read only inside config/', function (): void {
    expect(Rules::environmentReads(Codebase::codeOutsideConfig()))->toBe([]);
});

test('S-05: no secret written in the code (keys, tokens, private keys)', function (): void {
    expect(Rules::secretLiterals([...Codebase::applicationCode(), ...Codebase::tests()]))->toBe([]);
});

test('S-05: env() for a secret has no default value in config/', function (): void {
    expect(Rules::secretDefaults(Codebase::scanner()->files(['config'])))->toBe([]);
});

test('ADR-0003: no forgotten debug call (dd, dump, var_dump, ray, exit)', function (): void {
    expect(Rules::debugCalls(Codebase::applicationCode()))->toBe([]);
});

test('ADR-0004: only config/database.php and the classes of config/system-jobs.php use the pgsql_system connection', function (): void {
    /** @var list<class-string> $systemJobs */
    $systemJobs = require Codebase::root().'/config/system-jobs.php';

    $allowed = ['config/database.php'];
    foreach ($systemJobs as $class) {
        $file = (string) (new ReflectionClass($class))->getFileName();
        $allowed[] = substr($file, strlen(Codebase::root()) + 1);
    }

    $outside = array_values(array_filter(
        Rules::systemConnectionUses(Codebase::applicationCode()),
        static fn (string $finding): bool => ! in_array(strstr($finding, ':', true), $allowed, true),
    ));

    expect($systemJobs)->not->toBeEmpty()
        ->and($outside)->toBe([]);
});

test('ADR-0007: only the FileStorage adapter reaches the filesystem (Storage facade, Flysystem, AWS SDK)', function (): void {
    $code = Codebase::applicationCode();
    $adapters = array_values(array_filter($code, static fn (string $file): bool => str_starts_with($file, Rules::STORAGE_ADAPTERS)));
    $outside = array_values(array_diff($code, $adapters));

    expect(Rules::filesystemAccess($adapters))->not->toBeEmpty('The adapter itself must be seen by the detector.')
        ->and(Rules::filesystemAccess($outside))->toBe([]);
});
