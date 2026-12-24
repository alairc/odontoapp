<?php

declare(strict_types=1);

use App\Modules\ModuleRegistry;

function registryConfig(array $modules = [], array $shared = ['name' => 'Shared', 'schema' => 'shared', 'provider' => null]): array
{
    return ['shared' => $shared, 'modules' => $modules];
}

test('ADR-0001: the search_path lists the business schemas, then shared, then public', function (): void {
    $registry = ModuleRegistry::fromArray(registryConfig([
        'Patients' => ['schema' => 'patients'],
        'Scheduling' => ['schema' => 'scheduling', 'provider' => null],
    ]));

    expect($registry->searchPath())->toBe('patients,scheduling,shared,public')
        ->and($registry->schemas())->toBe(['shared', 'patients', 'scheduling'])
        ->and($registry->modules[1]->namespace())->toBe('OdontoApp\Scheduling')
        ->and($registry->modules[1]->migrationsPath())->toBe('src/Scheduling/Infrastructure/Migrations');
});

test('ADR-0001: with no business module the search_path is shared, public', function (): void {
    expect(ModuleRegistry::fromArray(registryConfig())->searchPath())->toBe('shared,public');
});

test('ADR-0001: an invalid module list is refused', function (array $config, string $message): void {
    expect(fn () => ModuleRegistry::fromArray($config))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'missing keys' => [['modules' => []], 'needs the "shared" and "modules" keys'],
    'name not PascalCase' => [registryConfig(['patients' => ['schema' => 'patients']]), 'use PascalCase'],
    'schema not snake_case' => [registryConfig(['Patients' => ['schema' => 'Patients']]), 'schema must be snake_case'],
    'schema missing' => [registryConfig(['Patients' => []]), 'schema must be snake_case'],
    'reserved schema' => [registryConfig(['Patients' => ['schema' => 'public']]), 'is reserved'],
    'repeated schema' => [registryConfig(['Patients' => ['schema' => 'shared']]), 'Repeated module schema: shared'],
    'repeated name' => [registryConfig(['Shared' => ['schema' => 'other']]), 'Repeated module name: Shared'],
    'provider not a string' => [registryConfig(['Patients' => ['schema' => 'patients', 'provider' => 1]]), 'provider must be a class name'],
]);

test('ADR-0001: config/modules.php itself is valid', function (): void {
    $registry = ModuleRegistry::fromFile(dirname(__DIR__, 3).'/config/modules.php');

    expect($registry->shared->schema)->toBe('shared');
});
