<?php

declare(strict_types=1);

namespace Tests\Support\Isolation;

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Routing\UrlGenerator;
use LogicException;
use OdontoApp\IdentityAccess\Infrastructure\Auth\IdentityUserProvider;
use OdontoApp\IdentityAccess\Infrastructure\Auth\SessionUser;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\TestCase;

/**
 * S-02 by route (ADR-0004, Conformidade; RN-IAM-001): for every API route with a
 * resource parameter, creates the resource in clinic B, calls the route as the
 * titular of clinic A and expects 404 with a *_NOT_FOUND code. The same call as
 * the titular of clinic B must succeed, otherwise a route that always answers
 * 404 would pass without proving anything.
 *
 * Both callers are real users of IdentityAccess. As titulars they hold every
 * permission (RN-IAM-014), so a 403 never hides the 404 (ADR-0015).
 */
final class CrossTenantProbe
{
    /**
     * @param  array<string, CrossTenantFixture|class-string<CrossTenantFixture>>  $fixtures  "METHOD uri" => fixture
     * @param  string  $prefix  only routes whose URI starts with it (the self-tests probe only their own routes)
     * @return array{checked: list<string>, failures: list<string>}
     */
    public static function run(TestCase $test, array $fixtures, string $prefix = 'api/'): array
    {
        $checked = [];
        $failures = [];
        $a = self::account(ClinicInput::CNPJ, 'titular.a@clinica-a.example');
        $b = self::account(ClinicInput::OTHER_CNPJ, 'titular.b@clinica-b.example');

        foreach (self::resourceRoutes($prefix) as $route) {
            $method = self::method($route);
            $key = "{$method} {$route->uri()}";
            $fixture = $fixtures[$key] ?? null;
            unset($fixtures[$key]);

            if ($fixture === null) {
                $failures[] = "{$key}: rota com parâmetro de recurso sem fixture em CrossTenantFixtures (RN-IAM-001)";

                continue;
            }

            $fixture = is_string($fixture) ? app($fixture) : $fixture;
            $call = $fixture->create($b['clinic'], $b['user']);
            $uri = app(UrlGenerator::class)->toRoute($route, $call->parameters, false);

            $other = $test->actingAs(self::sessionUser($a['user']))->json($method, $uri, $call->payload);

            if ($other->status() !== 404 || ! str_ends_with((string) $other->json('code', ''), 'NOT_FOUND')) {
                $failures[] = trim("{$key}: a outra clínica recebeu {$other->status()} ".$other->json('code', '')).' (esperado 404 *_NOT_FOUND)';
            }

            $owner = $test->actingAs(self::sessionUser($b['user']))->json($method, $uri, $call->payload);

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
    private static function resourceRoutes(string $prefix): array
    {
        return array_values(array_filter(
            app(Router::class)->getRoutes()->getRoutes(),
            static fn (Route $route): bool => str_starts_with($route->uri(), 'api/') && str_starts_with($route->uri(), $prefix) && $route->parameterNames() !== [],
        ));
    }

    private static function method(Route $route): string
    {
        return array_values(array_diff($route->methods(), ['HEAD']))[0];
    }

    /**
     * A registered account and its titular, the caller of the probe.
     *
     * @return array{clinic: Uuid, user: Uuid}
     */
    public static function account(string $document, string $email): array
    {
        IdentityInput::mailer();

        return IdentityInput::account($document, $email);
    }

    /** The user as the session guard restores it on each request. */
    public static function sessionUser(Uuid $userId): SessionUser
    {
        app('auth')->forgetGuards();

        return app(IdentityUserProvider::class)->retrieveById($userId->value)
            ?? throw new LogicException('The probe user must exist.');
    }
}
