<?php

declare(strict_types=1);

namespace Tests\Support\Authorization;

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Routing\UrlGenerator;
use OdontoApp\IdentityAccess\Application\Port\PermissionStore;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use ReflectionClass;
use ReflectionNamedType;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;
use Tests\TestCase;

/**
 * S-08 by route (ADR-0015, Conformidade): for every API route whose controller
 * calls a use case marked #[RequiresPermission], a user without the key gets
 * 403 FORBIDDEN naming it in reasons[0].missing_permission, and the same user,
 * once granted the key, is let through. The second call proves the fixture
 * reaches the use case, so a route that always answers 403 does not pass.
 *
 * The caller is a collaborator of a real account, who receives every key on
 * joining (RN-IAM-021) and loses only the one under test.
 */
final class PermissionRouteProbe
{
    /**
     * @param  array<string, class-string<CrossTenantFixture>>  $fixtures  "METHOD uri" => fixture
     * @param  string  $prefix  only routes whose URI starts with it (the self-tests probe only their own routes)
     * @return array{checked: list<string>, failures: list<string>}
     */
    public static function run(TestCase $test, array $fixtures, string $prefix = 'api/'): array
    {
        $checked = [];
        $failures = [];
        $account = CrossTenantProbe::account(ClinicInput::CNPJ, IdentityInput::TITULAR_EMAIL);

        foreach (self::guardedRoutes($prefix) as [$route, $permission]) {
            $method = array_values(array_diff($route->methods(), ['HEAD']))[0];
            $key = "{$method} {$route->uri()}";
            $fixture = $fixtures[$key] ?? null;
            unset($fixtures[$key]);

            if ($fixture === null) {
                $failures[] = "{$key}: rota que exige {$permission} sem fixture em PermissionRouteFixtures (S-08)";

                continue;
            }

            $instance = app($fixture);
            $caller = $instance instanceof CallerFixture
                ? $instance->caller($account['clinic'], $account['user'])
                : IdentityInput::collaboratorOf($account['clinic'], $account['user'], 'sem.'.bin2hex(random_bytes(4)).'@clinica.example');
            self::store($account['clinic'], fn (PermissionStore $store) => $store->revoke($caller, [$permission]));

            $call = $instance instanceof CallerFixture
                ? $instance->createFor($account['clinic'], $account['user'], $caller)
                : $instance->create($account['clinic'], $account['user']);
            $uri = app(UrlGenerator::class)->toRoute($route, $call->parameters, false);

            $without = $test->actingAs(CrossTenantProbe::sessionUser($caller))->json($method, $uri, $call->payload);

            if ($without->status() !== 403 || $without->json('code') !== 'FORBIDDEN' || $without->json('reasons.0.missing_permission') !== $permission) {
                $failures[] = trim("{$key}: sem {$permission} recebeu {$without->status()} ".$without->json('code', '')).' (esperado 403 FORBIDDEN com missing_permission)';
            }

            self::store($account['clinic'], fn (PermissionStore $store) => $store->grant($caller, [$permission], null, app(Clock::class)->now()));
            $with = $test->actingAs(CrossTenantProbe::sessionUser($caller))->json($method, $uri, $call->payload);

            if (! $with->isSuccessful()) {
                $failures[] = "{$key}: com {$permission} recebeu {$with->status()}; a fixture não alcança o caso de uso e o teste não prova nada";
            }

            $checked[] = $key;
        }

        foreach (array_keys($fixtures) as $stale) {
            $failures[] = "{$stale}: fixture sem rota que exija permissão (rota renomeada ou caso de uso sem #[RequiresPermission]?)";
        }

        return ['checked' => $checked, 'failures' => $failures];
    }

    /**
     * The API routes under the prefix whose controller takes a use case marked
     * #[RequiresPermission], with the key it requires.
     *
     * @return list<array{Route, string}>
     */
    public static function guardedRoutes(string $prefix = 'api/'): array
    {
        $guarded = [];

        foreach (app(Router::class)->getRoutes()->getRoutes() as $route) {
            $controller = $route->getControllerClass();

            if (! str_starts_with($route->uri(), 'api/') || ! str_starts_with($route->uri(), $prefix) || $controller === null || ! class_exists($controller)) {
                continue;
            }

            foreach ((new ReflectionClass($controller))->getConstructor()?->getParameters() ?? [] as $parameter) {
                $type = $parameter->getType();

                if (! $type instanceof ReflectionNamedType || $type->isBuiltin() || ! class_exists($type->getName())) {
                    continue;
                }

                foreach ((new ReflectionClass($type->getName()))->getAttributes(RequiresPermission::class) as $attribute) {
                    $guarded[] = [$route, $attribute->newInstance()->permission];
                }
            }
        }

        return $guarded;
    }

    /**
     * @param  callable(PermissionStore): void  $change
     */
    private static function store(Uuid $clinicId, callable $change): void
    {
        InTenant::run($clinicId, fn () => $change(app(PermissionStore::class)));
    }
}
