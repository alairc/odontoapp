<?php

declare(strict_types=1);

use OdontoApp\Backoffice\Interfaces\Http\Middleware\GuardBackofficeHost;
use OdontoApp\Backoffice\Interfaces\Http\Middleware\RestrictToAllowedIps;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\Support\Backoffice\BackofficeHttp;

/*
 * The backoffice host over HTTP (ADR-0016 §1 and §2): the IP allowlist, the
 * routes each host answers, and the cookie of its own. The tests run with
 * BACKOFFICE_ALLOWED_IPS=127.0.0.1, the IP of a test request.
 */

mutates(GuardBackofficeHost::class, RestrictToAllowedIps::class);

test('CA-BKO-001: from an IP outside the list the backoffice answers 404, the login included', function (string $method, string $path): void {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->call($method, BackofficeHttp::URL.BackofficeHttp::path($path))
        ->assertNotFound()
        ->assertCookieMissing(BackofficeHttp::COOKIE);
})->with([
    'login' => ['GET', '/login'],
    'home' => ['GET', '/'],
    'second factor' => ['GET', '/entrar/codigo'],
    'logout' => ['POST', '/logout'],
    'livewire update' => ['POST', 'livewire.update'],
    'unknown path' => ['GET', '/nada-aqui'],
]);

test('RN-BKO-002: from an allowed IP the login page opens', function (): void {
    $this->get(BackofficeHttp::URL.'/login')
        ->assertOk()
        ->assertSee('Backoffice do OdontoApp')
        ->assertSee('/css/filament/', false);
});

test('CA-BKO-003: an empty list lets nobody in', function (): void {
    config(['backoffice.allowed_ips' => []]);

    $this->get(BackofficeHttp::URL.'/login')->assertNotFound();
});

test('RN-BKO-003: the list takes single IPs and CIDR ranges, IPv4 and IPv6', function (string $ip, bool $allowed): void {
    config(['backoffice.allowed_ips' => ['198.51.100.7', '10.20.0.0/16', '2001:db8::/32']]);

    $this->withServerVariables(['REMOTE_ADDR' => $ip])
        ->get(BackofficeHttp::URL.'/login')
        ->assertStatus($allowed ? 200 : 404);
})->with([
    'listed IP' => ['198.51.100.7', true],
    'next IP' => ['198.51.100.8', false],
    'in the range' => ['10.20.255.1', true],
    'out of the range' => ['10.21.0.1', false],
    'IPv6 in the range' => ['2001:db8::1', true],
    'IPv6 out of the range' => ['2001:db9::1', false],
]);

test('CA-BKO-002: a forged X-Forwarded-For does not open the backoffice', function (): void {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->withHeader('X-Forwarded-For', '127.0.0.1')
        ->get(BackofficeHttp::URL.'/login')
        ->assertNotFound();
});

test('RN-BKO-004: behind a trusted proxy, the IP it reports is the one checked', function (string $client, int $status): void {
    config(['trustedproxy.proxies' => ['10.0.0.5']]);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->withHeader('X-Forwarded-For', $client)
        ->get(BackofficeHttp::URL.'/login')
        ->assertStatus($status);
})->with([
    'allowed client' => ['127.0.0.1', 200],
    'other client' => ['203.0.113.9', 404],
]);

test('RN-BKO-001: the backoffice host answers only the panel', function (string $method, string $path): void {
    $this->call($method, BackofficeHttp::URL.$path)->assertNotFound();
})->with([
    'API of the app' => ['GET', '/api/v1/me'],
    'login of the app' => ['POST', '/api/v1/auth/login'],
    'health check' => ['GET', '/up'],
]);

test('RN-BKO-001: the other hosts never answer Livewire nor the routes of Filament', function (string $method, string $path): void {
    $this->call($method, BackofficeHttp::path($path))->assertNotFound();
    $this->call($method, 'http://app.odontoapp.example'.BackofficeHttp::path($path))->assertNotFound();
})->with([
    'livewire update' => ['POST', 'livewire.update'],
    'livewire script' => ['GET', 'livewire.script'],
    'export download' => ['GET', '/filament/exports/1/download'],
    'import failures' => ['GET', '/filament/imports/1/failed-rows/download'],
]);

test('CA-BKO-004: the backoffice session has a cookie of its own, secure and strict', function (): void {
    $response = $this->get(BackofficeHttp::URL.'/login')->assertOk();
    $cookie = BackofficeHttp::cookie($response, BackofficeHttp::COOKIE);

    expect($cookie)->not->toBeNull()
        ->and($cookie?->isSecure())->toBeTrue()
        ->and($cookie?->isHttpOnly())->toBeTrue()
        ->and($cookie?->getSameSite())->toBe(Cookie::SAMESITE_STRICT)
        ->and($cookie?->getDomain())->toBeNull()
        ->and($cookie?->getPath())->toBe('/')
        ->and($cookie?->getExpiresTime())->toBe(0)
        ->and(BackofficeHttp::cookie($response, (string) config('session.cookie')))->toBeNull();
});

test('CA-BKO-004: after the backoffice, the app gets its own cookie again', function (): void {
    $this->get(BackofficeHttp::URL.'/login')->assertOk();

    $response = $this->withHeader('Origin', (string) config('app.url'))->getJson(config('app.url').'/api/v1/auth/captcha')->assertOk();

    expect(BackofficeHttp::cookie($response, (string) config('session.cookie')))->not->toBeNull()
        ->and(BackofficeHttp::cookie($response, BackofficeHttp::COOKIE))->toBeNull()
        ->and(config('session.cookie'))->not->toContain('backoffice')
        ->and(app('session')->driver()->getName())->toBe(config('session.cookie'));
});
