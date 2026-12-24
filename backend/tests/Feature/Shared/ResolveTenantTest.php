<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Tenancy\TenantNotResolved;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Interfaces\Http\Middleware\ResolveTenant;
use Tests\Support\Tenancy\TestMember;

mutates(ResolveTenant::class);

/*
 * ADR-0004 §2: the TenantContext of a request comes from the authenticated user,
 * never from a request parameter; it is written on the connection at the start
 * and cleared at the end.
 */

const TENANT_A = '01936a00-0000-7000-8000-00000000000a';
const TENANT_B = '01936a00-0000-7000-8000-00000000000b';

beforeEach(function (): void {
    $describe = fn (): array => [
        'active' => app(TenantContext::class)->isActive(),
        'clinic' => app(TenantContext::class)->isActive() ? app(TenantContext::class)->clinicId()->value : null,
        'setting' => DB::scalar("select current_setting('app.clinic_id', true)"),
        'time_zone' => app(Clock::class)->timeZone()->getName(),
    ];

    Route::middleware(['api', 'auth'])->get('api/v1/_test/tenant/{clinic_id?}', $describe);
    Route::middleware('api')->get('api/v1/_test/public', $describe);
});

test('ADR-0004: the clinic and time zone of the request come from the authenticated user', function (): void {
    $this->actingAs(TestMember::of(TENANT_A, 'America/Manaus'))
        ->getJson('/api/v1/_test/tenant')
        ->assertOk()
        ->assertExactJson(['active' => true, 'clinic' => TENANT_A, 'setting' => TENANT_A, 'time_zone' => 'America/Manaus']);
});

test('ADR-0004: no route parameter, query string or header chooses the clinic', function (): void {
    $this->actingAs(TestMember::of(TENANT_A))
        ->getJson('/api/v1/_test/tenant/'.TENANT_B.'?clinic_id='.TENANT_B, ['X-Clinic-Id' => TENANT_B])
        ->assertOk()
        ->assertJsonPath('clinic', TENANT_A)
        ->assertJsonPath('setting', TENANT_A);
});

test('ADR-0004: the tenant is left at the end of the request and the connection keeps no clinic', function (): void {
    $this->actingAs(TestMember::of(TENANT_A))->getJson('/api/v1/_test/tenant')->assertOk();

    expect(app(TenantContext::class)->isActive())->toBeFalse()
        ->and(DB::scalar("select current_setting('app.clinic_id', true)"))->toBe('');
});

test('ADR-0004: two requests of different clinics in a row never mix', function (): void {
    $this->actingAs(TestMember::of(TENANT_A))->getJson('/api/v1/_test/tenant')->assertJsonPath('setting', TENANT_A);
    $this->actingAs(TestMember::of(TENANT_B))->getJson('/api/v1/_test/tenant')->assertJsonPath('setting', TENANT_B);
});

test('ADR-0004: a guest request has no tenant, in the default time zone', function (): void {
    $this->getJson('/api/v1/_test/public')
        ->assertOk()
        ->assertJsonPath('active', false)
        ->assertJsonPath('time_zone', 'America/Sao_Paulo');
});

test('ADR-0004: an authenticated user without a clinic fails closed with 500', function (): void {
    $reported = [];
    app(ExceptionHandler::class)->reportable(function (Throwable $error) use (&$reported): void {
        $reported[] = $error::class;
    });

    $this->actingAs(new GenericUser(['id' => 'operator']))
        ->getJson('/api/v1/_test/tenant')
        ->assertStatus(500)
        ->assertJsonPath('code', 'INTERNAL_ERROR');

    expect($reported)->toBe([TenantNotResolved::class])
        ->and(app(TenantContext::class)->isActive())->toBeFalse();
});

test('ADR-0004: the tenant is left even when the request fails', function (): void {
    Route::middleware(['api', 'auth'])->get('api/v1/_test/tenant-fails', fn () => throw new RuntimeException('boom'));

    $this->actingAs(TestMember::of(TENANT_A))->getJson('/api/v1/_test/tenant-fails')->assertStatus(500);

    expect(app(TenantContext::class)->isActive())->toBeFalse()
        ->and(DB::scalar("select current_setting('app.clinic_id', true)"))->toBe('');
});
