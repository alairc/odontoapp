<?php

declare(strict_types=1);

namespace Tests\Support\Isolation;

use DateTimeZone;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Routing\UrlGenerator;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Tenancy\TestMember;
use Tests\TestCase;

/**
 * S-02 by route (ADR-0004, Conformidade; RN-IAM-001): for every API route with a
 * resource parameter, creates the resource in clinic B, calls the route as a user
 * of clinic A and expects 404 NOT_FOUND. The same call as clinic B must succeed,
 * otherwise a route that always answers 404 would pass without proving anything.
 */
final class CrossTenantProbe
{
    public const string CLINIC_A = '01936a00-0000-7000-8000-0000000000c1';

    public const string CLINIC_B = '01936a00-0000-7000-8000-0000000000c2';

    /**
     * @param  array<string, CrossTenantFixture|class-string<CrossTenantFixture>>  $fixtures  "METHOD uri" => fixture
     * @return array{checked: list<string>, failures: list<string>}
     */
    public static function run(TestCase $test, array $fixtures): array
    {
        $checked = [];
        $failures = [];

        foreach (self::resourceRoutes() as $route) {
            $method = self::method($route);
            $key = "{$method} {$route->uri()}";
            $fixture = $fixtures[$key] ?? null;
            unset($fixtures[$key]);

            if ($fixture === null) {
                $failures[] = "{$key}: rota com parâmetro de recurso sem fixture em CrossTenantFixtures (RN-IAM-001)";

                continue;
            }

            $fixture = is_string($fixture) ? app($fixture) : $fixture;
            $call = app(TenantContext::class)->run(self::tenant(self::CLINIC_B), $fixture->create(...));
            $uri = app(UrlGenerator::class)->toRoute($route, $call->parameters, false);

            $other = $test->actingAs(TestMember::of(self::CLINIC_A))->json($method, $uri, $call->payload);

            if ($other->status() !== 404 || $other->json('code') !== 'NOT_FOUND') {
                $failures[] = trim("{$key}: a outra clínica recebeu {$other->status()} ".$other->json('code', '')).' (esperado 404 NOT_FOUND)';
            }

            $owner = $test->actingAs(TestMember::of(self::CLINIC_B))->json($method, $uri, $call->payload);

            if (! $owner->isSuccessful()) {
                $failures[] = "{$key}: a própria clínica recebeu {$owner->status()}; a fixture não alcança o recurso e o teste não prova nada";
            }

            $checked[] = $key;
        }

        foreach (array_keys($fixtures) as $stale) {
            $failures[] = "{$stale}: fixture sem rota correspondente (rota renomeada ou removida?)";
        }

        return ['checked' => $checked, 'failures' => $failures];
    }

    /**
     * @return list<Route>
     */
    private static function resourceRoutes(): array
    {
        return array_values(array_filter(
            app(Router::class)->getRoutes()->getRoutes(),
            static fn (Route $route): bool => str_starts_with($route->uri(), 'api/') && $route->parameterNames() !== [],
        ));
    }

    private static function method(Route $route): string
    {
        return array_values(array_diff($route->methods(), ['HEAD']))[0];
    }

    private static function tenant(string $clinicId): Tenant
    {
        return new Tenant(new Uuid($clinicId), new DateTimeZone('America/Sao_Paulo'));
    }
}
