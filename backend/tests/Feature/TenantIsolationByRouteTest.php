<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\Isolation\CrossTenantFixtures;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Isolation\ExampleRecordRoutes;
use Tests\Support\Isolation\Fixtures\ExampleRecordFixture;

/*
 * S-02 generated from the route list (ADR-0004, Conformidade): every API route
 * with a resource parameter answers 404 to a user of another clinic. The
 * self-tests prove the probe on example routes over testing.tenant_records,
 * which never filter by clinic_id: RLS does.
 */

test('RN-IAM-001: every API route with a resource parameter answers 404 to another clinic (S-02)', function (): void {
    ExampleRecordRoutes::register();

    $result = CrossTenantProbe::run($this, [
        ...CrossTenantFixtures::all(),
        'GET api/v1/_test/tenant-records/{record}' => ExampleRecordFixture::class,
        'DELETE api/v1/_test/tenant-records/{record}' => ExampleRecordFixture::class,
    ]);

    expect($result['failures'])->toBe([])
        ->and($result['checked'])->toContain(
            'GET api/v1/users/{user}/permissions',
            'PUT api/v1/users/{user}/permissions',
            'PUT api/v1/users/{user}/kind',
            'GET api/v1/_test/tenant-records/{record}',
            'DELETE api/v1/_test/tenant-records/{record}',
        );
});

test('S-02: a delete from another clinic answers 404 and leaves the record in place', function (): void {
    ExampleRecordRoutes::register();
    $a = CrossTenantProbe::account(ClinicInput::CNPJ, 'titular.a@clinica-a.example');
    $b = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'titular.b@clinica-b.example');
    $call = (new ExampleRecordFixture)->create($b['clinic'], $b['user']);
    $uri = '/api/v1/_test/tenant-records/'.$call->parameters['record'];

    $this->actingAs(CrossTenantProbe::sessionUser($a['user']))
        ->deleteJson($uri)
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('code', 'NOT_FOUND');

    $this->actingAs(CrossTenantProbe::sessionUser($b['user']))
        ->getJson($uri)
        ->assertOk()
        ->assertJsonPath('label', 'ficha fictícia');
});

test('S-02: a resource route without a fixture fails the probe (self-test)', function (): void {
    ExampleRecordRoutes::register();

    $result = CrossTenantProbe::run($this, ['GET api/v1/_test/tenant-records/{record}' => ExampleRecordFixture::class], ExampleRecordRoutes::PREFIX);

    expect($result['failures'])->toBe([
        'DELETE api/v1/_test/tenant-records/{record}: rota com parâmetro de recurso sem fixture em CrossTenantFixtures (RN-IAM-001)',
    ])->and($result['checked'])->toBe(['GET api/v1/_test/tenant-records/{record}']);
});

test('S-02: a route that answers another clinic with 200 fails the probe (self-test)', function (): void {
    Route::middleware(['api', 'auth'])->get('api/v1/_test/leaky/{record}', fn (string $record): array => ['id' => $record]);

    $result = CrossTenantProbe::run($this, ['GET api/v1/_test/leaky/{record}' => ExampleRecordFixture::class], ExampleRecordRoutes::PREFIX);

    expect($result['failures'])->toBe(['GET api/v1/_test/leaky/{record}: a outra clínica recebeu 200 (esperado 404 *_NOT_FOUND)']);
});

test('S-02: a route that answers 404 with a code that is not *_NOT_FOUND fails the probe (self-test)', function (): void {
    Route::middleware(['api', 'auth'])->get('api/v1/_test/odd/{record}', fn () => response()->json(['code' => 'GONE'], 404));

    $result = CrossTenantProbe::run($this, ['GET api/v1/_test/odd/{record}' => ExampleRecordFixture::class], ExampleRecordRoutes::PREFIX);

    expect($result['failures'][0])->toBe('GET api/v1/_test/odd/{record}: a outra clínica recebeu 404 GONE (esperado 404 *_NOT_FOUND)');
});

test('S-02: a route that answers 404 even to its own clinic fails the probe, as it proves nothing (self-test)', function (): void {
    Route::middleware(['api', 'auth'])->put('api/v1/_test/dead/{record}', fn () => abort(404));

    $result = CrossTenantProbe::run($this, ['PUT api/v1/_test/dead/{record}' => ExampleRecordFixture::class], ExampleRecordRoutes::PREFIX);

    expect($result['failures'])->toBe([
        'PUT api/v1/_test/dead/{record}: a própria clínica recebeu 404; a fixture não alcança o recurso e o teste não prova nada',
    ]);
});

test('S-02: a fixture whose route no longer exists fails the probe (self-test)', function (): void {
    $result = CrossTenantProbe::run($this, ['GET api/v1/_test/gone/{record}' => ExampleRecordFixture::class], ExampleRecordRoutes::PREFIX);

    expect($result['failures'])->toBe(['GET api/v1/_test/gone/{record}: fixture sem rota correspondente (rota renomeada ou removida?)'])
        ->and($result['checked'])->toBe([]);
});

test('S-02: routes without a parameter or outside api/ are not probed (self-test)', function (): void {
    Route::middleware(['api', 'auth'])->get('api/v1/_test/tenant-records', fn (): array => []);
    Route::get('_test/web/{page}', fn (string $page): string => $page);

    expect(CrossTenantProbe::run($this, [], ExampleRecordRoutes::PREFIX)['failures'])->toBe([]);
});
