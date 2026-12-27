<?php

declare(strict_types=1);

use Tests\Architecture\Support\Fixture;
use Tests\Architecture\Support\Rules;

/*
 * Self-test of the detectors used by the architecture suite. On a codebase without
 * violations every rule test passes, including a rule that detects nothing; these
 * tests prove each detector still catches what it must (fixture "Violations") and
 * leaves alone what it must not (fixture "Compliant").
 */

$schemas = ['scheduling', 'patients', 'shared'];

$detectors = [
    'S-01' => ['Security', static fn (array $files): array => Rules::sessionLogins($files)],
    'S-03' => ['Security', static fn (array $files): array => Rules::rawSqlWithValues($files)],
    'S-04' => ['Security', static fn (array $files): array => Rules::publicFileWrites($files)],
    'S-05-env' => ['Security', static fn (array $files): array => Rules::environmentReads($files)],
    'S-05-secret' => ['Security', static fn (array $files): array => Rules::secretLiterals($files)],
    'S-05-default' => ['Security', static fn (array $files): array => Rules::secretDefaults($files)],
    'debug' => ['Security', static fn (array $files): array => Rules::debugCalls($files)],
    'system-db' => ['Security', static fn (array $files): array => Rules::systemConnectionUses($files)],
    'storage' => ['Storage', static fn (array $files): array => Rules::filesystemAccess($files)],
    'clock' => ['Domain', static fn (array $files): array => Rules::clockReads($files)],
    'float' => ['Domain', static fn (array $files): array => Rules::floats($files)],
    'sleep' => ['Domain', static fn (array $files): array => Rules::sleeps($files)],
    'columns' => ['Migrations', static fn (array $files): array => Rules::forbiddenColumnTypes($files)],
    'schema' => ['Migrations', static fn (array $files): array => Rules::foreignSchemaReferences($files, 'scheduling', $schemas)],
    'qualify' => ['Migrations', static fn (array $files): array => Rules::unqualifiedTables($files, 'scheduling', migrations: true)],
];

foreach ($detectors as $tag => [$group, $detector]) {
    test("ADR-0003: the {$tag} detector finds every marked violation and nothing else", function () use ($tag, $group, $detector): void {
        $expected = Fixture::markedLines("{$group}/Violations", $tag);
        $found = $detector([Fixture::path("{$group}/Violations")]);

        expect($expected)->not->toBeEmpty('A fixture without violations would prove nothing.')
            ->and(Fixture::foundLines($found))->toBe($expected);
    });

    test("ADR-0003: the {$tag} detector raises nothing on compliant code", function () use ($group, $detector): void {
        expect($detector([Fixture::path("{$group}/Compliant")]))->toBe([]);
    });
}
