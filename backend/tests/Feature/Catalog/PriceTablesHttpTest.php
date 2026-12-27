<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Application\CatalogView;
use OdontoApp\Catalog\Application\PriceTables\ChangePriceTable;
use OdontoApp\Catalog\Application\PriceTables\CreatePriceTable;
use OdontoApp\Catalog\Application\PriceTables\ListPriceTables;
use OdontoApp\Catalog\Application\PriceTables\RemovePriceTable;
use OdontoApp\Catalog\Infrastructure\Persistence\PostgresPriceTableRepository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * Price tables of the clinic (RN-CAT-003, RN-CAT-013, RN-CAT-020, D-086).
 * Maria Teles is the titular; Rafael Couto is a Professional who will lose
 * catalog.manage.
 */

mutates(
    ListPriceTables::class,
    CreatePriceTable::class,
    ChangePriceTable::class,
    RemovePriceTable::class,
    CatalogRules::class,
    CatalogView::class,
    PostgresPriceTableRepository::class,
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
    $this->particular = CatalogInput::particular($this->clinic);
    $this->create = fn (array $body): TestResponse => $this->postJson('/api/v1/price-tables', $body);
    $this->list = fn (): array => array_map(
        static fn (array $table): array => [$table['name'], $table['active'], $table['particular']],
        $this->getJson('/api/v1/price-tables')->assertOk()->json('data'),
    );
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->get());
});

test('RN-CAT-013: whoever has catalog.manage creates a health insurance table, active, and the creation is audited', function (): void {
    $response = ($this->create)(['name' => ' Odonto   Saúde ']);

    $response->assertCreated();
    expect($response->json('data'))->toMatchArray(['name' => 'Odonto Saúde', 'active' => true, 'particular' => false, 'version' => 1]);

    $audit = ($this->audits)('catalog.price_table_created')->sole();
    expect($audit->subject_id)->toBe($response->json('data.id'))
        ->and($audit->subject_type)->toBe('catalog.price_table')
        ->and(json_decode($audit->metadata, true))->toBe(['name' => 'Odonto Saúde']);
});

test('RN-CAT-013: the name has 3 to 100 characters and is unique in the clinic, case and accents ignored', function (): void {
    CatalogInput::insuranceTable($this->clinic, 'Odonto Saúde');

    expect(($this->codes)(($this->create)(['name' => 'ODONTO SAUDE'])->assertUnprocessable()))->toBe([['PRICE_TABLE_DUPLICATED', 'name']])
        ->and(($this->codes)(($this->create)(['name' => 'particular'])->assertUnprocessable()))->toBe([['PRICE_TABLE_DUPLICATED', 'name']])
        ->and(($this->codes)(($this->create)(['name' => 'Uv'])->assertUnprocessable()))->toBe([['CATALOG_NAME_TOO_SHORT', 'name']])
        ->and(($this->codes)(($this->create)(['name' => str_repeat('a', 101)])->assertUnprocessable()))->toBe([['CATALOG_NAME_TOO_LONG', 'name']]);

    ($this->create)(['name' => 'Uni'])->assertCreated();
});

test('RN-CAT-020: any member lists the tables, active and inactive: the Particular first, then by name', function (): void {
    CatalogInput::insuranceTable($this->clinic, 'Odonto Saúde');
    $inactive = CatalogInput::insuranceTable($this->clinic, 'amil Dental');
    $this->putJson("/api/v1/price-tables/{$inactive->value}", ['version' => 1, 'name' => 'amil Dental', 'active' => false])->assertOk();
    $this->putJson("/api/v1/users/{$this->rafael->value}/permissions", ['permissions' => []])->assertNoContent();
    ($this->as)($this->rafael);

    expect(($this->list)())->toBe([
        ['Particular', true, true],
        ['amil Dental', false, false],
        ['Odonto Saúde', true, false],
    ]);
});

test('RN-CAT-013: a health insurance table is renamed, inactivated and reactivated with the version seen, and each change is audited', function (): void {
    $table = CatalogInput::insuranceTable($this->clinic, 'Odonto Saúde');

    $response = $this->putJson("/api/v1/price-tables/{$table->value}", ['version' => 1, 'name' => 'Odonto Saúde Plus', 'active' => false])->assertOk();
    expect($response->json('data'))->toMatchArray(['name' => 'Odonto Saúde Plus', 'active' => false, 'version' => 2])
        ->and(json_decode(($this->audits)('catalog.price_table_changed')->sole()->metadata, true))
        ->toEqual(['name' => 'Odonto Saúde Plus', 'active' => false, 'name_before' => 'Odonto Saúde', 'active_before' => true]);

    $this->putJson("/api/v1/price-tables/{$table->value}", ['version' => 1, 'name' => 'Odonto', 'active' => true])->assertConflict();
    $this->putJson("/api/v1/price-tables/{$table->value}", ['version' => 2, 'name' => 'Odonto Saúde Plus', 'active' => true])->assertOk()->assertJsonPath('data.active', true);
});

test('RN-CAT-013: the Particular may be renamed, but never inactivated nor removed (CA-CAT-001)', function (): void {
    $this->putJson("/api/v1/price-tables/{$this->particular->value}", ['version' => 1, 'name' => 'Particular', 'active' => false])
        ->assertUnprocessable()->assertJsonPath('code', 'PRICE_TABLE_PROTECTED');
    $this->deleteJson("/api/v1/price-tables/{$this->particular->value}", ['version' => 1])
        ->assertUnprocessable()->assertJsonPath('code', 'PRICE_TABLE_PROTECTED');

    $this->putJson("/api/v1/price-tables/{$this->particular->value}", ['version' => 1, 'name' => 'Tabela própria', 'active' => true])
        ->assertOk()->assertJsonPath('data.particular', true);
    expect(($this->list)())->toBe([['Tabela própria', true, true]]);
});

test('RN-CAT-013: a health insurance table is removed with the version seen, and the removal is audited', function (): void {
    $table = CatalogInput::insuranceTable($this->clinic, 'Odonto Saúde');

    $this->deleteJson("/api/v1/price-tables/{$table->value}", ['version' => 2])->assertConflict();
    $this->deleteJson("/api/v1/price-tables/{$table->value}", ['version' => 1])->assertNoContent();

    expect(($this->list)())->toBe([['Particular', true, true]])
        ->and(json_decode(($this->audits)('catalog.price_table_removed')->sole()->metadata, true))->toBe(['name' => 'Odonto Saúde']);
    $this->deleteJson("/api/v1/price-tables/{$table->value}", ['version' => 1])->assertNotFound()->assertJsonPath('code', 'PRICE_TABLE_NOT_FOUND');
});

test('RN-CAT-013: the database keeps one Particular per clinic, always active', function (): void {
    $second = ['table_id' => Uuid::generate(app(Clock::class))->value, 'clinic_id' => $this->clinic->value, 'name' => 'Outra particular', 'name_key' => 'outra particular', 'active' => true, 'particular' => true, 'version' => 1];
    expect(fn () => InTenant::run($this->clinic, static fn () => DB::table('catalog.price_tables')->insert($second)))->toThrow(UniqueConstraintViolationException::class);
    expect(fn () => InTenant::run($this->clinic, fn () => DB::table('catalog.price_tables')->where('table_id', $this->particular->value)->update(['active' => false])))
        ->toThrow(QueryException::class);
});

test('RN-CAT-020: without catalog.manage nothing changes in the price tables', function (): void {
    $table = CatalogInput::insuranceTable($this->clinic, 'Odonto Saúde');
    $this->putJson("/api/v1/users/{$this->rafael->value}/permissions", ['permissions' => []])->assertNoContent();
    ($this->as)($this->rafael);

    ($this->create)(['name' => 'Amil Dental'])->assertForbidden();
    $this->putJson("/api/v1/price-tables/{$table->value}", ['version' => 1, 'name' => 'Odonto', 'active' => false])->assertForbidden();
    $this->deleteJson("/api/v1/price-tables/{$table->value}", ['version' => 1])->assertForbidden();

    expect(($this->list)())->toBe([['Particular', true, true], ['Odonto Saúde', true, false]]);
});
