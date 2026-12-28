<?php

declare(strict_types=1);

use OdontoApp\Catalog\Contracts\PriceTables;
use OdontoApp\Catalog\Contracts\ProcedureCatalog;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
use OdontoApp\Catalog\Domain\ValueObject\CatalogName;
use OdontoApp\Catalog\Infrastructure\Persistence\PostgresPriceTables;
use OdontoApp\Catalog\Infrastructure\Persistence\PostgresProcedureCatalog;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The contracts the Catalog offers to Patients and TreatmentPlans (PRD-005
 * §3): the active price tables (RN-PAC-008, RN-PLA-003), and the procedures a
 * plan may offer, active and with a price in the table (RN-CAT-015).
 */

mutates(PostgresPriceTables::class, PostgresProcedureCatalog::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-25 09:00:00', 'America/Sao_Paulo'));
    $this->clinic = Uuid::generate(app(Clock::class));
    $this->in = fn (callable $call) => InTenant::run($this->clinic, $call);
});

test('RN-CAT-014: PriceTables gives the active tables, the Particular first, any table of the clinic and the Particular\'s id', function (): void {
    $particular = CatalogInput::particular($this->clinic);
    $amil = CatalogInput::insuranceTable($this->clinic, 'amil Dental');
    $odonto = CatalogInput::insuranceTable($this->clinic, 'Odonto Saúde');
    ($this->in)(static function () use ($amil): void {
        $table = app(PriceTableRepository::class)->get($amil);
        $table->change(1, CatalogName::priceTable('amil Dental'), false);
        app(PriceTableRepository::class)->save($table);
    });
    $other = Uuid::generate(app(Clock::class));
    $foreign = CatalogInput::insuranceTable($other, 'Odonto Saúde');

    ($this->in)(function () use ($particular, $amil, $odonto, $foreign): void {
        $tables = app(PriceTables::class);

        expect($tables->activeTables())->toBe([
            ['id' => $particular->value, 'name' => 'Particular', 'particular' => true],
            ['id' => $odonto->value, 'name' => 'Odonto Saúde', 'particular' => false],
        ])->and($tables->table($amil))->toBe(['id' => $amil->value, 'name' => 'amil Dental', 'active' => false, 'particular' => false])
            ->and($tables->table($foreign))->toBeNull()
            ->and($tables->particularId())->toBe($particular->value);
    });

    InTenant::run($other, static fn () => expect(app(PriceTables::class)->particularId())->toBeNull());
});

test('RN-REL-020: PriceTables names the given tables of the clinic, inactive ones too, and leaves out the others', function (): void {
    $amil = CatalogInput::insuranceTable($this->clinic, 'amil Dental');
    $odonto = CatalogInput::insuranceTable($this->clinic, 'Odonto Saúde');
    CatalogInput::insuranceTable($this->clinic, 'Bradesco Dental');
    ($this->in)(static function () use ($amil): void {
        $table = app(PriceTableRepository::class)->get($amil);
        $table->change(1, CatalogName::priceTable('amil Dental'), false);
        app(PriceTableRepository::class)->save($table);
    });
    $elsewhere = CatalogInput::insuranceTable(Uuid::generate(app(Clock::class)), 'Outra clínica');

    expect(($this->in)(static fn (): array => app(PriceTables::class)->names([$odonto, $amil, $elsewhere])))
        ->toEqual([$amil->value => 'amil Dental', $odonto->value => 'Odonto Saúde'])
        ->and(($this->in)(static fn (): array => app(PriceTables::class)->names([])))->toBe([]);
});

test('CA-CAT-004: ProcedureCatalog offers only active procedures with a price in the table; R$ 0,00 counts, no price does not (CA-CAT-003)', function (): void {
    $table = CatalogInput::insuranceTable($this->clinic, 'Odonto Saúde');
    $other = CatalogInput::insuranceTable($this->clinic, 'Amil Dental');
    $dentistica = CatalogInput::group($this->clinic, 'Dentística');
    $endo = CatalogInput::group($this->clinic, 'Endodontia');
    $resina = CatalogInput::procedure($this->clinic, $dentistica, 'Restauração em resina', 'RES', '85100196');
    $selante = CatalogInput::procedure($this->clinic, $dentistica, 'Aplicação de selante');
    $inactive = CatalogInput::procedure($this->clinic, $dentistica, 'Clareamento caseiro', active: false);
    $canal = CatalogInput::procedure($this->clinic, $endo, 'Tratamento de canal');
    $semPreco = CatalogInput::procedure($this->clinic, $endo, 'Pulpotomia');
    CatalogInput::price($this->clinic, $table, $resina, 9500);
    CatalogInput::price($this->clinic, $table, $selante, 0);
    CatalogInput::price($this->clinic, $table, $inactive, 20000);
    CatalogInput::price($this->clinic, $table, $canal, 50000);
    CatalogInput::price($this->clinic, $other, $semPreco, 7000);

    ($this->in)(function () use ($table, $dentistica, $resina, $selante, $inactive, $canal, $semPreco): void {
        $catalog = app(ProcedureCatalog::class);
        $names = static fn (array $offered): array => array_map(static fn (array $procedure): string => $procedure['name'], $offered);

        expect($names($catalog->offered($table, '', null, 50)))->toBe(['Aplicação de selante', 'Restauração em resina', 'Tratamento de canal'])
            ->and($names($catalog->offered($table, '', null, 2)))->toBe(['Aplicação de selante', 'Restauração em resina'])
            ->and($names($catalog->offered($table, 'RESTAURACAO', null, 50)))->toBe(['Restauração em resina'])
            ->and($names($catalog->offered($table, 'res', $dentistica, 50)))->toBe(['Restauração em resina'])
            ->and($names($catalog->offered($table, '851001', null, 50)))->toBe(['Restauração em resina'])
            ->and($names($catalog->offered($table, '', $dentistica, 50)))->toBe(['Aplicação de selante', 'Restauração em resina'])
            ->and($catalog->offeredProcedure($table, $canal))->toBe([
                'id' => $canal->value, 'name' => 'Tratamento de canal', 'group_id' => $catalog->offered($table, 'canal', null, 1)[0]['group_id'], 'group_name' => 'Endodontia', 'price_cents' => 50000,
            ])
            ->and($catalog->offeredProcedure($table, $selante)['price_cents'] ?? null)->toBe(0)
            ->and($catalog->offeredProcedure($table, $inactive))->toBeNull()
            ->and($catalog->offeredProcedure($table, $semPreco))->toBeNull()
            ->and($catalog->offeredProcedure($table, $resina)['group_id'] ?? null)->toBe($dentistica->value);
    });
});
