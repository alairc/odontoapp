<?php

declare(strict_types=1);

use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Architecture\Support\Codebase;
use Tests\Support\IdentityAccess\Members;

/*
 * ADR-0015, Conformidade: every use case declares the permission it checks,
 * why it needs none, or that only a backoffice operator runs it (T-099), and
 * no controller decides permissions itself. A use case
 * is a concrete class of a module's Application layer with a public handle().
 */

/**
 * @return list<ReflectionClass<object>>
 */
$useCases = static function (): array {
    $classes = [];

    foreach (Codebase::modules()->modules as $module) {
        foreach (Codebase::scanner()->files([$module->path().'/Application']) as $file) {
            $class = $module->namespace().'\\'.str_replace(['/', '.php'], ['\\', ''], substr($file, strlen($module->path()) + 1));

            if (! class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            if ($reflection->isInstantiable() && $reflection->hasMethod('handle') && $reflection->getMethod('handle')->isPublic()) {
                $classes[] = $reflection;
            }
        }
    }

    return $classes;
};

/**
 * @param  list<ReflectionClass<object>>  $classes
 * @return list<string>
 */
$badDeclarations = static function (array $classes): array {
    $wrong = [];

    foreach ($classes as $class) {
        $declared = count($class->getAttributes(RequiresPermission::class))
            + count($class->getAttributes(NoPermissionRequired::class))
            + count($class->getAttributes(RequiresOperator::class));

        if ($declared !== 1) {
            $wrong[] = "{$class->getShortName()}: {$declared} declarations";
        }
    }

    return $wrong;
};

test('ADR-0015: every use case declares exactly one of #[RequiresPermission], #[NoPermissionRequired] or #[RequiresOperator]', function () use ($useCases, $badDeclarations): void {
    $classes = $useCases();

    expect($badDeclarations($classes))->toBe([])
        ->and(array_map(static fn (ReflectionClass $class): string => $class->getShortName(), $classes))
        ->toContain('RegisterClinic', 'LogIn', 'InviteUser', 'ChangeUserPermissions', 'CreateAccount', 'ChangeTitular');
});

/**
 * @param  list<ReflectionClass<object>>  $classes
 * @return list<string>
 */
$operatorWithoutGate = static function (array $classes): array {
    $wrong = [];

    foreach ($classes as $class) {
        if ($class->getAttributes(RequiresOperator::class) === []) {
            continue;
        }

        $types = array_map(static fn (ReflectionParameter $p): string => (string) $p->getType(), $class->getConstructor()?->getParameters() ?? []);

        if (! in_array(OperatorGate::class, $types, true)) {
            $wrong[] = "{$class->getShortName()}: requires an operator but does not receive the OperatorGate";
        }
    }

    return $wrong;
};

test('T-099: a use case for an operator receives the OperatorGate', function () use ($useCases, $operatorWithoutGate): void {
    expect($operatorWithoutGate($useCases()))->toBe([]);
});

test('T-099: an operator use case without the OperatorGate is reported (self-test)', function () use ($operatorWithoutGate): void {
    $without = new ReflectionClass(new #[RequiresOperator] class
    {
        public function handle(): void {}
    });
    $gate = new class implements OperatorGate
    {
        public function operatorId(bool $stepUp = false): Uuid
        {
            return new Uuid('01936a00-0000-7000-8000-0000000000bb');
        }
    };
    $with = new ReflectionClass(new #[RequiresOperator(stepUp: true)] class($gate)
    {
        public function __construct(public OperatorGate $operators) {}

        public function handle(): void {}
    });

    expect($operatorWithoutGate([$without, $with]))->toHaveCount(1)
        ->and($operatorWithoutGate([$without])[0])->toEndWith('does not receive the OperatorGate');
});

test('ADR-0015: a use case without a declaration, or with both, is reported (self-test)', function () use ($badDeclarations): void {
    $none = new ReflectionClass(new class
    {
        public function handle(): void {}
    });
    $both = new ReflectionClass(new #[RequiresPermission('users.view')] #[NoPermissionRequired(reason: 'x')] class
    {
        public function handle(): void {}
    });
    $one = new ReflectionClass(new #[NoPermissionRequired(reason: 'x')] class
    {
        public function handle(): void {}
    });
    $operatorAndPermission = new ReflectionClass(new #[RequiresOperator] #[RequiresPermission('users.view')] class
    {
        public function handle(): void {}
    });
    $operator = new ReflectionClass(new #[RequiresOperator] class
    {
        public function handle(): void {}
    });

    expect(array_map(static fn (string $finding): string => substr($finding, -14), $badDeclarations([$none, $both, $one, $operatorAndPermission, $operator])))
        ->toBe(['0 declarations', '2 declarations', '2 declarations']);
});

test('ADR-0015: a use case that requires a permission names a key of the catalog and receives the Authorizer', function () use ($useCases): void {
    $catalog = Members::catalog();
    $wrong = [];

    foreach ($useCases() as $class) {
        foreach ($class->getAttributes(RequiresPermission::class) as $attribute) {
            $key = $attribute->newInstance()->permission;

            if (! $catalog->has(new Permission($key))) {
                $wrong[] = "{$class->getName()}: {$key} is not in the catalog";
            }

            $parameters = $class->getConstructor()?->getParameters() ?? [];
            $types = array_map(static fn (ReflectionParameter $p): string => (string) $p->getType(), $parameters);

            if (! in_array(Authorizer::class, $types, true)) {
                $wrong[] = "{$class->getName()}: requires {$key} but does not receive the Authorizer";
            }
        }
    }

    expect($wrong)->toBe([]);
});

test('ADR-0015: no controller decides permissions (Gate, can(), authorize())', function (): void {
    $files = [];
    foreach (Codebase::modules()->all() as $module) {
        $files = [...$files, ...Codebase::scanner()->files([$module->path().'/Interfaces'])];
    }
    $files = [...$files, ...Codebase::scanner()->files(['app/Http'])];

    expect(Codebase::scanner()->methodCalls($files, ['can', 'cannot', 'authorize', 'allows', 'denies']))->toBe([])
        ->and(Codebase::scanner()->stringsMatching($files, '/Gate/'))->toBe([])
        ->and(array_values(array_filter($files, static fn (string $file): bool => str_contains((string) file_get_contents(Codebase::root().'/'.$file), 'Facades\\Gate'))))->toBe([]);
});
