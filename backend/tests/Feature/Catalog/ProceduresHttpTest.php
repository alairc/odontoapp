<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Application\CatalogView;
use OdontoApp\Catalog\Application\Procedures\ChangeProcedure;
use OdontoApp\Catalog\Application\Procedures\CreateProcedure;
use OdontoApp\Catalog\Application\Procedures\ListProcedures;
use OdontoApp\Catalog\Application\Procedures\ProcedureAudit;
use OdontoApp\Catalog\Application\Procedures\RemoveProcedure;
use OdontoApp\Catalog\Infrastructure\Persistence\PostgresProcedureRepository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * Procedures of the clinic (RN-CAT-002, RN-CAT-006, RN-CAT-016, RN-CAT-019,
 * RN-CAT-020, D-086). Maria Teles is the titular; Rafael Couto is a
 * Professional who will lose catalog.manage.
 */

mutates(
    ListProcedures::class,
    CreateProcedure::class,
    ChangeProcedure::class,
    RemoveProcedure::class,
    ProcedureAudit::class,
    CatalogRules::class,
    CatalogView::class,
    PostgresProcedureRepository::class,
);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-25 09:00:00', 'America/Sao_Paulo'));
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->dentistica = CatalogInput::group($this->clinic, 'Dentística');
    $this->endo = CatalogInput::group($this->clinic, 'Endodontia');
    $this->create = fn (array $body): TestResponse => $this->postJson('/api/v1/procedures', $body);
    $this->names = fn (string $query = ''): array => array_column($this->getJson('/api/v1/procedures'.$query)->assertOk()->json('data'), 'name');
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->get());
});

test('RN-CAT-002: whoever has catalog.manage creates a procedure, active, with code and TUSS optional, and the creation is audited', function (): void {
    $response = ($this->create)(['group_id' => $this->dentistica->value, 'name' => ' Restauração   em resina ', 'code' => ' RES-01 ', 'tuss_code' => '85100196']);

    $response->assertCreated();
    expect($response->json('data'))->toMatchArray([
        'group_id' => $this->dentistica->value,
        'name' => 'Restauração em resina',
        'code' => 'RES-01',
        'tuss_code' => '85100196',
        'active' => true,
        'version' => 1,
    ]);

    $audit = ($this->audits)('catalog.procedure_created')->sole();
    expect($audit->subject_id)->toBe($response->json('data.id'))
        ->and($audit->subject_type)->toBe('catalog.procedure')
        ->and(json_decode($audit->metadata, true))->toEqual(['group_id' => $this->dentistica->value, 'name' => 'Restauração em resina', 'code' => 'RES-01', 'tuss_code' => '85100196', 'active' => true]);

    expect(($this->create)(['group_id' => $this->endo->value, 'name' => 'Pulpotomia', 'code' => '', 'tuss_code' => ' '])->assertCreated()->json('data'))
        ->toMatchArray(['code' => null, 'tuss_code' => null]);
});

test('RN-CAT-002: every problem comes at once: name and code unique in the clinic, TUSS only digits, a group of the clinic', function (): void {
    CatalogInput::procedure($this->clinic, $this->dentistica, 'Restauração em resina', 'RES-01');
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'outra@example.com');
    $foreignGroup = CatalogInput::group($other['clinic'], 'Cirurgia');

    expect(($this->codes)(($this->create)(['group_id' => $foreignGroup->value, 'name' => 'RESTAURACAO EM RESINA', 'code' => 'res-01', 'tuss_code' => '85.10.019-6'])->assertUnprocessable()))->toBe([
        ['PROCEDURE_NAME_TAKEN', 'name'],
        ['PROCEDURE_CODE_TAKEN', 'code'],
        ['TUSS_CODE_INVALID', 'tuss_code'],
        ['PROCEDURE_GROUP_NOT_FOUND', 'group_id'],
    ])->and(($this->codes)(($this->create)(['name' => 'Abc', 'code' => str_repeat('x', 21), 'tuss_code' => '12345678901'])->assertUnprocessable()))->toBe([
        ['CATALOG_NAME_TOO_SHORT', 'name'],
        ['PROCEDURE_CODE_TOO_LONG', 'code'],
        ['TUSS_CODE_INVALID', 'tuss_code'],
        ['PROCEDURE_GROUP_REQUIRED', 'group_id'],
    ])->and(($this->codes)(($this->create)(['group_id' => 'nao-e-um-id', 'name' => str_repeat('a', 151)])->assertUnprocessable()))->toBe([
        ['CATALOG_NAME_TOO_LONG', 'name'],
        ['PROCEDURE_GROUP_NOT_FOUND', 'group_id'],
    ]);
});

test('RN-CAT-019: any member lists the active procedures by group and then by name; inactive ones only when asked, removed ones never', function (): void {
    CatalogInput::procedure($this->clinic, $this->endo, 'Tratamento endodôntico unirradicular');
    CatalogInput::procedure($this->clinic, $this->dentistica, 'restauração em resina');
    CatalogInput::procedure($this->clinic, $this->dentistica, 'Clareamento caseiro', active: false);
    CatalogInput::procedure($this->clinic, $this->dentistica, 'Aplicação de selante');
    $removed = CatalogInput::procedure($this->clinic, $this->endo, 'Pulpotomia');
    $this->deleteJson("/api/v1/procedures/{$removed->value}", ['version' => 1])->assertNoContent();
    $this->putJson("/api/v1/users/{$this->rafael->value}/permissions", ['permissions' => []])->assertNoContent();
    ($this->as)($this->rafael);

    expect(($this->names)())->toBe(['Aplicação de selante', 'restauração em resina', 'Tratamento endodôntico unirradicular'])
        ->and(($this->names)('?inactive=1'))->toBe(['Aplicação de selante', 'Clareamento caseiro', 'restauração em resina', 'Tratamento endodôntico unirradicular'])
        ->and(($this->names)('?group_id='.$this->endo->value))->toBe(['Tratamento endodôntico unirradicular']);
});

test('RN-CAT-019: the search looks in the name without accents and case, in the code and in the TUSS code', function (): void {
    CatalogInput::procedure($this->clinic, $this->endo, 'Tratamento endodôntico unirradicular', 'END-1', '85200166');
    CatalogInput::procedure($this->clinic, $this->dentistica, 'Restauração em resina', 'res_2', '85100196');
    CatalogInput::procedure($this->clinic, $this->dentistica, 'Faceta 100% cerâmica');

    expect(($this->names)('?q=ENDODONTICO'))->toBe(['Tratamento endodôntico unirradicular'])
        ->and(($this->names)('?q=restauracao'))->toBe(['Restauração em resina'])
        ->and(($this->names)('?q=end-'))->toBe(['Tratamento endodôntico unirradicular'])
        ->and(($this->names)('?q=851001'))->toBe(['Restauração em resina'])
        ->and(($this->names)('?q=100%25'))->toBe(['Faceta 100% cerâmica'])
        ->and(($this->names)('?q=s_2'))->toBe(['Restauração em resina'])
        ->and(($this->names)('?q=e_d'))->toBe([])
        ->and(($this->names)('?q=implante'))->toBe([]);
});

test('RN-CAT-006: a procedure is changed with the version seen: moved to another group, inactivated and reactivated, and each change is audited', function (): void {
    $procedure = CatalogInput::procedure($this->clinic, $this->dentistica, 'Clareamento dental', 'CLA', '85400076');

    $response = $this->putJson("/api/v1/procedures/{$procedure->value}", [
        'version' => 1, 'group_id' => $this->endo->value, 'name' => 'Clareamento dental de consultório', 'code' => 'CLA', 'tuss_code' => '85400076', 'active' => false,
    ])->assertOk();

    expect($response->json('data'))->toMatchArray(['group_id' => $this->endo->value, 'name' => 'Clareamento dental de consultório', 'active' => false, 'version' => 2])
        ->and(json_decode(($this->audits)('catalog.procedure_changed')->sole()->metadata, true))->toEqual([
            'group_id' => $this->endo->value,
            'name' => 'Clareamento dental de consultório',
            'code' => 'CLA',
            'tuss_code' => '85400076',
            'active' => false,
            'group_id_before' => $this->dentistica->value,
            'name_before' => 'Clareamento dental',
            'active_before' => true,
        ]);

    $this->putJson("/api/v1/procedures/{$procedure->value}", ['version' => 1, 'group_id' => $this->endo->value, 'name' => 'Clareamento', 'active' => true])
        ->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
    expect($this->putJson("/api/v1/procedures/{$procedure->value}", ['version' => 2, 'group_id' => $this->endo->value, 'name' => 'Clareamento dental de consultório', 'active' => true])->assertOk()->json('data'))
        ->toMatchArray(['code' => null, 'tuss_code' => null, 'active' => true, 'version' => 3]);
});

test('RN-CAT-002: a procedure keeps its own name and code when changed, and may not take another one\'s', function (): void {
    CatalogInput::procedure($this->clinic, $this->dentistica, 'Restauração em resina', 'RES');
    $procedure = CatalogInput::procedure($this->clinic, $this->dentistica, 'Selante', 'SEL');

    $this->putJson("/api/v1/procedures/{$procedure->value}", ['version' => 1, 'group_id' => $this->dentistica->value, 'name' => 'SELANTE', 'code' => 'sel', 'active' => true])->assertOk();
    expect(($this->codes)($this->putJson("/api/v1/procedures/{$procedure->value}", ['version' => 2, 'group_id' => $this->dentistica->value, 'name' => 'Restauracao em resina', 'code' => 'Res', 'active' => true])->assertUnprocessable()))
        ->toBe([['PROCEDURE_NAME_TAKEN', 'name'], ['PROCEDURE_CODE_TAKEN', 'code']]);
});

test('RN-CAT-016: removing a procedure is logical: it leaves the lists, frees its name and code, and is audited', function (): void {
    $procedure = CatalogInput::procedure($this->clinic, $this->dentistica, 'Restauração em resina', 'RES');

    $this->deleteJson("/api/v1/procedures/{$procedure->value}", ['version' => 2])->assertConflict();
    $this->deleteJson("/api/v1/procedures/{$procedure->value}", ['version' => 1])->assertNoContent();

    $row = InTenant::run($this->clinic, static fn () => DB::table('catalog.procedures')->where('procedure_id', $procedure->value)->sole());
    expect($row->removed_at)->not->toBeNull()
        ->and(($this->names)('?inactive=1'))->toBe([])
        ->and(json_decode(($this->audits)('catalog.procedure_removed')->sole()->metadata, true))->toBe(['name' => 'Restauração em resina']);

    $this->deleteJson("/api/v1/procedures/{$procedure->value}", ['version' => 2])->assertNotFound()->assertJsonPath('code', 'PROCEDURE_NOT_FOUND');
    $this->putJson("/api/v1/procedures/{$procedure->value}", ['version' => 2, 'group_id' => $this->dentistica->value, 'name' => 'Restauração', 'active' => true])->assertNotFound();
    ($this->create)(['group_id' => $this->dentistica->value, 'name' => 'Restauração em resina', 'code' => 'RES'])->assertCreated();
});

test('RN-CAT-020: without catalog.manage nothing changes in the procedures', function (): void {
    $procedure = CatalogInput::procedure($this->clinic, $this->dentistica, 'Restauração em resina');
    $this->putJson("/api/v1/users/{$this->rafael->value}/permissions", ['permissions' => []])->assertNoContent();
    ($this->as)($this->rafael);

    ($this->create)(['group_id' => $this->dentistica->value, 'name' => 'Selante'])->assertForbidden();
    $this->putJson("/api/v1/procedures/{$procedure->value}", ['version' => 1, 'group_id' => $this->dentistica->value, 'name' => 'Resina', 'active' => true])->assertForbidden();
    $this->deleteJson("/api/v1/procedures/{$procedure->value}", ['version' => 1])->assertForbidden();

    expect(($this->names)())->toBe(['Restauração em resina']);
});
