<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Isolation\CrossTenantFixtures;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\TestMember;

/*
 * S-02 generated from the route list (ADR-0004, Conformidade): every API route
 * with a resource parameter answers 404 to a user of another clinic. Phase 1 has
 * no business route, so the probe is proven on example routes over
 * testing.tenant_records, which never filter by clinic_id: RLS does.
 */

function exampleRecordFixture(): CrossTenantFixture
{
    return new class implements CrossTenantFixture
    {
        public function create(): CrossTenantCall
        {
            $id = Uuid::generate(app(Clock::class))->value;

            DB::table('testing.tenant_records')->insert([
                'id' => $id,
                'clinic_id' => app(TenantContext::class)->clinicId()->value,
                'label' => 'ficha fictícia',
            ]);

            return new CrossTenantCall(['record' => $id]);
        }
    };
}

function registerExampleRecordRoutes(): void
{
    Route::middleware(['api', 'auth'])->group(function (): void {
        Route::get('api/v1/_test/tenant-records/{record}', function (string $record) {
            $row = DB::table('testing.tenant_records')->where('id', $record)->first();
            abort_if($row === null, 404);

            return ['id' => $row->id, 'label' => $row->label];
        });

        Route::delete('api/v1/_test/tenant-records/{record}', function (string $record) {
            abort_if(DB::table('testing.tenant_records')->where('id', $record)->delete() === 0, 404);

            return response()->noContent();
        });
    });
}

/**
 * @return array<string, CrossTenantFixture>
 */
function exampleRecordFixtures(): array
{
    return [
        'GET api/v1/_test/tenant-records/{record}' => exampleRecordFixture(),
        'DELETE api/v1/_test/tenant-records/{record}' => exampleRecordFixture(),
    ];
}

test('RN-IAM-001: every API route with a resource parameter answers 404 to another clinic (S-02)', function (): void {
    registerExampleRecordRoutes();

    $result = CrossTenantProbe::run($this, [...CrossTenantFixtures::all(), ...exampleRecordFixtures()]);

    expect($result['failures'])->toBe([])
        ->and($result['checked'])->toContain('GET api/v1/_test/tenant-records/{record}', 'DELETE api/v1/_test/tenant-records/{record}');
});

test('S-02: a delete from another clinic answers 404 and leaves the record in place', function (): void {
    registerExampleRecordRoutes();
    $call = app(TenantContext::class)->run(
        new Tenant(new Uuid(CrossTenantProbe::CLINIC_B), new DateTimeZone('America/Sao_Paulo')),
        exampleRecordFixture()->create(...),
    );
    $uri = '/api/v1/_test/tenant-records/'.$call->parameters['record'];

    $this->actingAs(TestMember::of(CrossTenantProbe::CLINIC_A))
        ->deleteJson($uri)
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('code', 'NOT_FOUND');

    $this->actingAs(TestMember::of(CrossTenantProbe::CLINIC_B))
        ->getJson($uri)
        ->assertOk()
        ->assertJsonPath('label', 'ficha fictícia');
});

test('S-02: a resource route without a fixture fails the probe (self-test)', function (): void {
    registerExampleRecordRoutes();

    $result = CrossTenantProbe::run($this, ['GET api/v1/_test/tenant-records/{record}' => exampleRecordFixture()]);

    expect($result['failures'])->toBe([
        'DELETE api/v1/_test/tenant-records/{record}: rota com parâmetro de recurso sem fixture em CrossTenantFixtures (RN-IAM-001)',
    ])->and($result['checked'])->toBe(['GET api/v1/_test/tenant-records/{record}']);
});

test('S-02: a route that answers another clinic with 200 fails the probe (self-test)', function (): void {
    Route::middleware(['api', 'auth'])->get('api/v1/_test/leaky/{record}', fn (string $record): array => ['id' => $record]);

    $result = CrossTenantProbe::run($this, ['GET api/v1/_test/leaky/{record}' => exampleRecordFixture()]);

    expect($result['failures'])->toBe(['GET api/v1/_test/leaky/{record}: a outra clínica recebeu 200 (esperado 404 NOT_FOUND)']);
});

test('S-02: a route that answers 404 even to its own clinic fails the probe, as it proves nothing (self-test)', function (): void {
    Route::middleware(['api', 'auth'])->put('api/v1/_test/dead/{record}', fn () => abort(404));

    $result = CrossTenantProbe::run($this, ['PUT api/v1/_test/dead/{record}' => exampleRecordFixture()]);

    expect($result['failures'])->toBe([
        'PUT api/v1/_test/dead/{record}: a própria clínica recebeu 404; a fixture não alcança o recurso e o teste não prova nada',
    ]);
});

test('S-02: a fixture whose route no longer exists fails the probe (self-test)', function (): void {
    $result = CrossTenantProbe::run($this, ['GET api/v1/_test/gone/{record}' => exampleRecordFixture()]);

    expect($result['failures'])->toBe(['GET api/v1/_test/gone/{record}: fixture sem rota correspondente (rota renomeada ou removida?)'])
        ->and($result['checked'])->toBe([]);
});

test('S-02: routes without a parameter or outside api/ are not probed (self-test)', function (): void {
    Route::middleware(['api', 'auth'])->get('api/v1/_test/tenant-records', fn (): array => []);
    Route::get('_test/web/{page}', fn (string $page): string => $page);

    expect(CrossTenantProbe::run($this, [])['failures'])->toBe([]);
});
