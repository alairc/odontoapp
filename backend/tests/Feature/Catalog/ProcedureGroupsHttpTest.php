<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Application\CatalogView;
use OdontoApp\Catalog\Application\Groups\CreateProcedureGroup;
use OdontoApp\Catalog\Application\Groups\ListProcedureGroups;
use OdontoApp\Catalog\Application\Groups\RemoveProcedureGroup;
use OdontoApp\Catalog\Application\Groups\RenameProcedureGroup;
use OdontoApp\Catalog\Infrastructure\Persistence\PostgresProcedureGroupRepository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * Procedure groups of the clinic (RN-CAT-001, RN-CAT-017, RN-CAT-020, D-086).
 * Maria Teles is the titular; Rafael Couto is a Professional who will lose
 * catalog.manage.
 */

mutates(
    ListProcedureGroups::class,
    CreateProcedureGroup::class,
    RenameProcedureGroup::class,
    RemoveProcedureGroup::class,
    CatalogRules::class,
    CatalogView::class,
    PostgresProcedureGroupRepository::class,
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
    $this->create = fn (array $body): TestResponse => $this->postJson('/api/v1/procedure-groups', $body);
    $this->list = fn (): array => $this->getJson('/api/v1/procedure-groups')->assertOk()->json('data');
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->get());
});

test('RN-CAT-001: whoever has catalog.manage creates a group, and the creation is audited', function (): void {
    $response = ($this->create)(['name' => '  Harmonização   orofacial ']);

    $response->assertCreated();
    expect($response->json('data'))->toMatchArray(['name' => 'Harmonização orofacial', 'procedures' => 0, 'version' => 1]);

    $audit = ($this->audits)('catalog.procedure_group_created')->sole();
    expect($audit->subject_id)->toBe($response->json('data.id'))
        ->and($audit->subject_type)->toBe('catalog.procedure_group')
        ->and($audit->actor_id)->toBe($this->maria->value)
        ->and(json_decode($audit->metadata, true))->toBe(['name' => 'Harmonização orofacial']);
});

test('RN-CAT-001: the name has 3 to 100 characters and is unique in the clinic, case and accents ignored', function (): void {
    CatalogInput::group($this->clinic, 'Prótese');

    expect(($this->codes)(($this->create)(['name' => 'PROTESE'])->assertUnprocessable()))->toBe([['PROCEDURE_GROUP_DUPLICATED', 'name']])
        ->and(($this->codes)(($this->create)(['name' => 'Ab'])->assertUnprocessable()))->toBe([['CATALOG_NAME_TOO_SHORT', 'name']])
        ->and(($this->codes)(($this->create)(['name' => str_repeat('a', 101)])->assertUnprocessable()))->toBe([['CATALOG_NAME_TOO_LONG', 'name']])
        ->and(($this->codes)(($this->create)([])->assertUnprocessable()))->toBe([['CATALOG_NAME_REQUIRED', 'name']]);

    ($this->create)(['name' => 'Laser'])->assertCreated();
});

test('RN-CAT-020: any member of the clinic lists the groups by name, with how many procedures each has, not counting the removed ones', function (): void {
    $dentistica = CatalogInput::group($this->clinic, 'dentística');
    $cirurgia = CatalogInput::group($this->clinic, 'Cirurgia');
    CatalogInput::procedure($this->clinic, $dentistica, 'Restauração em resina');
    CatalogInput::procedure($this->clinic, $dentistica, 'Clareamento dental', active: false);
    $removed = CatalogInput::procedure($this->clinic, $cirurgia, 'Exodontia simples');
    $this->deleteJson("/api/v1/procedures/{$removed->value}", ['version' => 1])->assertNoContent();
    $this->putJson("/api/v1/users/{$this->rafael->value}/permissions", ['permissions' => []])->assertNoContent();
    ($this->as)($this->rafael);

    expect(array_map(static fn (array $group): array => [$group['name'], $group['procedures']], ($this->list)()))->toBe([
        ['Cirurgia', 0],
        ['dentística', 2],
    ]);
});

test('RN-CAT-001: a group is renamed with the version seen, and the change is audited', function (): void {
    $group = CatalogInput::group($this->clinic, 'Periodontia');
    CatalogInput::procedure($this->clinic, $group, 'Raspagem subgengival');
    CatalogInput::group($this->clinic, 'Cirurgia');

    expect(($this->codes)($this->putJson("/api/v1/procedure-groups/{$group->value}", ['version' => 1, 'name' => 'cirurgia'])->assertUnprocessable()))
        ->toBe([['PROCEDURE_GROUP_DUPLICATED', 'name']]);

    $response = $this->putJson("/api/v1/procedure-groups/{$group->value}", ['version' => 1, 'name' => 'Periodontia clínica'])->assertOk();
    expect($response->json('data'))->toMatchArray(['name' => 'Periodontia clínica', 'procedures' => 1, 'version' => 2])
        ->and(json_decode(($this->audits)('catalog.procedure_group_renamed')->sole()->metadata, true))->toEqual(['from' => 'Periodontia', 'to' => 'Periodontia clínica']);

    $this->putJson("/api/v1/procedure-groups/{$group->value}", ['version' => 1, 'name' => 'Periodontia'])->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
    $this->putJson("/api/v1/procedure-groups/{$group->value}", ['version' => 2, 'name' => 'periodontia CLÍNICA'])->assertOk();
});

test('RN-CAT-017: a group is removed only when empty, counting the inactive procedures (CA-CAT-006)', function (): void {
    $group = CatalogInput::group($this->clinic, 'Estética');
    $procedure = CatalogInput::procedure($this->clinic, $group, 'Clareamento a laser', active: false);

    $this->deleteJson("/api/v1/procedure-groups/{$group->value}", ['version' => 1])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'PROCEDURE_GROUP_NOT_EMPTY');

    $this->deleteJson("/api/v1/procedures/{$procedure->value}", ['version' => 1])->assertNoContent();
    $this->deleteJson("/api/v1/procedure-groups/{$group->value}", ['version' => 2])->assertConflict();
    $this->deleteJson("/api/v1/procedure-groups/{$group->value}", ['version' => 1])->assertNoContent();

    expect(($this->list)())->toBe([])
        ->and(json_decode(($this->audits)('catalog.procedure_group_removed')->sole()->metadata, true))->toBe(['name' => 'Estética']);
    $this->deleteJson("/api/v1/procedure-groups/{$group->value}", ['version' => 1])->assertNotFound()->assertJsonPath('code', 'PROCEDURE_GROUP_NOT_FOUND');
});

test('RN-CAT-020: without catalog.manage nothing changes in the groups', function (): void {
    $group = CatalogInput::group($this->clinic, 'Ortodontia');
    $this->putJson("/api/v1/users/{$this->rafael->value}/permissions", ['permissions' => []])->assertNoContent();
    ($this->as)($this->rafael);

    ($this->create)(['name' => 'Implantodontia'])->assertForbidden();
    $this->putJson("/api/v1/procedure-groups/{$group->value}", ['version' => 1, 'name' => 'Orto'])->assertForbidden();
    $this->deleteJson("/api/v1/procedure-groups/{$group->value}", ['version' => 1])->assertForbidden();

    expect(array_column(($this->list)(), 'name'))->toBe(['Ortodontia']);
});
