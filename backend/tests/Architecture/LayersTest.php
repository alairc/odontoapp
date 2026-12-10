<?php

declare(strict_types=1);

use Tests\Architecture\Support\Codebase;

/*
 * Layers and module boundaries (ADR-0001 §3 and §5), generated from config/modules.php:
 * a module added to the list is covered with no change here.
 */

$registry = Codebase::modules();
$shared = $registry->shared;

/** Framework and libraries the domain never touches (rule 2). */
$frameworks = ['Illuminate', 'Laravel', 'Filament', 'Livewire', 'Carbon', 'Symfony', 'Doctrine', 'Psr', 'GuzzleHttp', 'App'];

/** Persistence that only Infrastructure uses (rule 3). */
$persistence = ['Illuminate\Support\Facades\DB', 'Illuminate\Database', 'Illuminate\Support\Facades\Schema'];

arch('ADR-0001: src/ never depends on the app/ glue')
    ->expect('OdontoApp')
    ->not->toUse('App');

arch('ADR-0001: every PHP file declares strict types')
    ->expect(['App', 'OdontoApp'])
    ->toUseStrictTypes();

arch('ADR-0001: no insecure PHP functions (eval, exec, unserialize, md5...)')
    ->preset()->security()
    ->ignoring('Tests');

foreach ($registry->all() as $module) {
    $others = array_values(array_filter($registry->modules, static fn ($other): bool => $other->name !== $module->name));

    /** Internals of the other business modules: only their Contracts are visible. */
    $otherInternals = [];
    foreach ($others as $other) {
        foreach (['Domain', 'Application', 'Infrastructure', 'Interfaces'] as $layer) {
            $otherInternals[] = $other->layer($layer);
        }
    }

    /** The shared kernel never depends on a business module, not even on its Contracts. */
    $forbiddenModules = $module->isShared
        ? array_map(static fn ($other): string => $other->namespace(), $others)
        : $otherInternals;

    $sharedOuterLayers = $module->isShared ? [] : [$shared->layer('Infrastructure'), $shared->layer('Interfaces')];

    arch("ADR-0001: {$module->name}\\Domain is pure PHP and depends only on the shared domain")
        ->expect($module->layer('Domain'))
        ->not->toUse([
            ...$frameworks,
            $module->layer('Application'),
            $module->layer('Infrastructure'),
            $module->layer('Interfaces'),
            $module->layer('Contracts'),
            $shared->layer('Application'),
            $shared->layer('Infrastructure'),
            $shared->layer('Interfaces'),
            ...array_map(static fn ($other): string => $other->namespace(), $others),
        ]);

    arch("ADR-0001: {$module->name}\\Application uses neither Infrastructure, Interfaces nor the database")
        ->expect($module->layer('Application'))
        ->not->toUse([
            $module->layer('Infrastructure'),
            $module->layer('Interfaces'),
            ...$persistence,
            ...$sharedOuterLayers,
            'Filament',
            'App',
            ...$forbiddenModules,
        ]);

    arch("ADR-0001: {$module->name}\\Interfaces never reaches the database or the persistence")
        ->expect($module->layer('Interfaces'))
        ->not->toUse([
            ...$persistence,
            $module->layer('Infrastructure').'\Persistence',
            'App',
            ...$forbiddenModules,
        ]);

    arch("ADR-0001: {$module->name}\\Contracts depends on nothing outside itself and the shared domain")
        ->expect($module->layer('Contracts'))
        ->not->toUse([
            ...$frameworks,
            $module->layer('Domain'),
            $module->layer('Application'),
            $module->layer('Infrastructure'),
            $module->layer('Interfaces'),
            $shared->layer('Application'),
            $shared->layer('Infrastructure'),
            $shared->layer('Interfaces'),
            ...array_map(static fn ($other): string => $other->namespace(), $others),
        ]);

    arch("ADR-0001: {$module->name}\\Infrastructure only reaches other modules through their Contracts")
        ->expect($module->layer('Infrastructure'))
        ->not->toUse(['App', ...$forbiddenModules]);

    arch("ADR-0001: value objects of {$module->name} are final and readonly")
        ->expect($module->layer('Domain').'\ValueObject')
        ->toBeFinal()
        ->toBeReadonly();
}
