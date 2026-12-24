<?php

declare(strict_types=1);

use Tests\Architecture\Support\Codebase;
use Tests\Architecture\Support\Rules;

/*
 * One schema per module, no FK and no JOIN across schemas (ADR-0001 §4, rule 1);
 * column conventions of rule 4 (D-04: money never float or decimal).
 */

$registry = Codebase::modules();
$knownSchemas = [...$registry->schemas(), 'public'];

foreach ($registry->all() as $module) {
    test("ADR-0001: {$module->name} only references its own schema ({$module->schema})", function () use ($module, $knownSchemas): void {
        expect(Rules::foreignSchemaReferences(Codebase::infrastructureOf($module), $module->schema, $knownSchemas))->toBe([]);
    });

    test("ADR-0001: every table named by {$module->name} is qualified with {$module->schema}.", function () use ($module): void {
        expect([
            ...Rules::unqualifiedTables(Codebase::infrastructureOf($module), $module->schema, migrations: false),
            ...Rules::unqualifiedTables(Codebase::migrationsOf($module), $module->schema, migrations: true),
        ])->toBe([]);
    });

    test("D-04: migrations of {$module->name} use bigint cents, timestamptz, application UUIDs and text + CHECK", function () use ($module): void {
        expect(Rules::forbiddenColumnTypes(Codebase::migrationsOf($module)))->toBe([]);
    });
}
