<?php

declare(strict_types=1);

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use OdontoApp\Shared\Domain\Error\DomainException;
use Tests\Support\Tenancy\TestMember;

/*
 * S-01: in the legacy, reporting an error logged the session in as user 1. Here
 * the exception handler only reports and renders: it never authenticates anyone
 * nor changes who is logged in.
 */

beforeEach(function (): void {
    Route::middleware('web')->group(function (): void {
        Route::get('_test/s01/boom', fn () => throw new RuntimeException('falha inesperada'));
        Route::get('_test/s01/domain', fn () => throw DomainException::notFound('PATIENT_NOT_FOUND', 'Paciente não encontrado.'));
        Route::get('_test/s01/who', fn () => ['user' => Auth::id()]);
    });
});

test('S-01: an exception does not authenticate a guest', function (string $route): void {
    $this->getJson("/_test/s01/{$route}")->assertStatus($route === 'boom' ? 500 : 404);

    $this->assertGuest();
    expect(collect(session()->all())->keys()->filter(fn (string $key): bool => str_starts_with($key, 'login_')))->toBeEmpty();

    $this->getJson('/_test/s01/who')->assertExactJson(['user' => null]);
})->with(['unexpected error' => ['boom'], 'domain error' => ['domain']]);

test('S-01: an exception does not change the authenticated user', function (string $route): void {
    $user = TestMember::of('01936a00-0000-7000-8000-00000000000a');

    $this->actingAs($user)->getJson("/_test/s01/{$route}")->assertStatus($route === 'boom' ? 500 : 404);

    $this->assertAuthenticatedAs($user);
    $this->getJson('/_test/s01/who')->assertExactJson(['user' => $user->getAuthIdentifier()]);
})->with(['unexpected error' => ['boom'], 'domain error' => ['domain']]);

test('S-01: an unexpected error is reported, a refused operation is not', function (): void {
    $reported = [];
    app(ExceptionHandler::class)->reportable(function (Throwable $error) use (&$reported): void {
        $reported[] = $error::class;
    });

    $this->getJson('/_test/s01/boom');
    $this->getJson('/_test/s01/domain');

    expect($reported)->toBe([RuntimeException::class]);
    $this->assertGuest();
});
