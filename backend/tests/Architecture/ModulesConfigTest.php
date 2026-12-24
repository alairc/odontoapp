<?php

declare(strict_types=1);

use App\Modules\Module;
use Tests\Architecture\Support\Codebase;

/*
 * config/modules.php is the single list the architecture rules are generated from
 * (ADR-0001 §8). If code could live outside it, it would escape every rule.
 */

test('ADR-0001: the shared kernel is OdontoApp\Shared with the shared schema', function (): void {
    $shared = Codebase::modules()->shared;

    expect($shared->name)->toBe('Shared')
        ->and($shared->schema)->toBe('shared')
        ->and($shared->namespace())->toBe('OdontoApp\Shared');
});

test('ADR-0001: every directory in src/ is declared in config/modules.php', function (): void {
    $declared = array_map(static fn (Module $module): string => $module->name, Codebase::modules()->all());
    $directories = array_map(basename(...), glob(Codebase::root().'/src/*', GLOB_ONLYDIR) ?: []);

    expect(array_values(array_diff($directories, $declared)))->toBe([]);
});

test('ADR-0001: every declared business module has its directory under src/', function (): void {
    $missing = array_filter(
        Codebase::modules()->modules,
        static fn (Module $module): bool => ! is_dir(Codebase::root().'/'.$module->path()),
    );

    expect(array_map(static fn (Module $module): string => $module->path(), array_values($missing)))->toBe([]);
});

test('ADR-0001: a declared provider exists and lives in its module Infrastructure', function (): void {
    $wrong = [];

    foreach (Codebase::modules()->all() as $module) {
        if ($module->provider === null) {
            continue;
        }

        if (! class_exists($module->provider) || ! str_starts_with($module->provider, $module->layer('Infrastructure').'\\')) {
            $wrong[] = "{$module->name}: {$module->provider}";
        }
    }

    expect($wrong)->toBe([]);
});

test('ADR-0001: migrations live in the modules, never in database/migrations', function (): void {
    expect(Codebase::scanner()->files(['database/migrations']))->toBe([]);
});
