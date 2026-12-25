<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Catalog\Application\Prices\ApplyPriceAdjustment;
use OdontoApp\Catalog\Application\Prices\PreviewPriceAdjustment;
use OdontoApp\Catalog\Infrastructure\Persistence\PostgresPriceRepository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * Price adjustment of a table, with a preview computed on the server, all or
 * nothing (RN-CAT-007, RN-CAT-018, CA-CAT-005, D-086).
 */

mutates(PreviewPriceAdjustment::class, ApplyPriceAdjustment::class, PostgresPriceRepository::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-25 09:00:00', 'America/Sao_Paulo'));
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->actingAs(CrossTenantProbe::sessionUser($this->maria));
    $this->table = CatalogInput::insuranceTable($this->clinic, 'Odonto Saúde');
    $this->dentistica = CatalogInput::group($this->clinic, 'Dentística');
    $this->endo = CatalogInput::group($this->clinic, 'Endodontia');
    $this->resina = CatalogInput::procedure($this->clinic, $this->dentistica, 'Restauração em resina');
    $this->selante = CatalogInput::procedure($this->clinic, $this->dentistica, 'Aplicação de selante');
    $this->clareamento = CatalogInput::procedure($this->clinic, $this->dentistica, 'Clareamento caseiro', active: false);
    $this->canal = CatalogInput::procedure($this->clinic, $this->endo, 'Tratamento de canal');
    $this->semPreco = CatalogInput::procedure($this->clinic, $this->endo, 'Pulpotomia');
    CatalogInput::price($this->clinic, $this->table, $this->resina, 3335);
    CatalogInput::price($this->clinic, $this->table, $this->selante, 0);
    CatalogInput::price($this->clinic, $this->table, $this->clareamento, 20000);
    CatalogInput::price($this->clinic, $this->table, $this->canal, 50001);
    $this->preview = fn (array $body): TestResponse => $this->postJson("/api/v1/price-tables/{$this->table->value}/adjustments/preview", $body);
    $this->apply = fn (array $body): TestResponse => $this->postJson("/api/v1/price-tables/{$this->table->value}/adjustments", $body);
    $this->lines = static fn (TestResponse $response): array => array_map(
        static fn (array $line): array => [$line['name'], $line['before_cents'], $line['after_cents']],
        $response->assertOk()->json('data.items'),
    );
    $this->stored = fn (): array => InTenant::run($this->clinic, fn () => DB::table('catalog.procedure_prices')->where('table_id', $this->table->value)->pluck('price_cents', 'procedure_id')->all());
});

test('CA-CAT-005: the preview of +10% over R$ 33,35 gives R$ 36,69, half a cent up, and saves nothing', function (): void {
    $before = ($this->stored)();
    $response = ($this->preview)(['percent' => '10']);

    expect($response->json('data.percent'))->toBe('10.00')
        ->and($response->json('data.table_id'))->toBe($this->table->value)
        ->and(($this->lines)($response))->toBe([
            ['Aplicação de selante', 0, 0],
            ['Restauração em resina', 3335, 3669],
            ['Tratamento de canal', 50001, 55001],
        ])
        ->and($response->json('data.items.1'))->toMatchArray(['procedure_id' => $this->resina->value, 'active' => true])
        ->and(($this->stored)())->toBe($before);
});

test('RN-CAT-018: the preview takes a group or procedures chosen one by one; the inactive ones only when asked or chosen', function (): void {
    expect(($this->lines)(($this->preview)(['percent' => '-12,5', 'group_id' => $this->dentistica->value])))->toBe([
        ['Aplicação de selante', 0, 0],
        ['Restauração em resina', 3335, 2918],
    ])->and(($this->lines)(($this->preview)(['percent' => -50, 'group_id' => $this->dentistica->value, 'inactive' => true])))->toBe([
        ['Aplicação de selante', 0, 0],
        ['Clareamento caseiro', 20000, 10000],
        ['Restauração em resina', 3335, 1668],
    ])->and(($this->lines)(($this->preview)(['percent' => '100', 'procedure_ids' => [$this->clareamento->value, $this->semPreco->value]])))->toBe([
        ['Clareamento caseiro', 20000, 40000],
    ]);
});

test('RN-CAT-018: the percentage goes from −50% to +100% with up to two decimals; a group must be the clinic\'s; something must have a price', function (): void {
    $codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->assertUnprocessable()->json('violations'));

    expect($codes(($this->preview)(['percent' => '100.01', 'group_id' => Uuid::generate(app(Clock::class))->value, 'procedure_ids' => ['x']])))->toBe([
        ['ADJUSTMENT_PERCENT_INVALID', 'percent'],
        ['PROCEDURE_GROUP_NOT_FOUND', 'group_id'],
        ['UUID_INVALID', 'procedure_ids.0'],
    ])->and($codes(($this->preview)(['percent' => '-50.01'])))->toBe([['ADJUSTMENT_PERCENT_INVALID', 'percent']])
        ->and($codes(($this->preview)(['percent' => '1.234'])))->toBe([['ADJUSTMENT_PERCENT_INVALID', 'percent']])
        ->and($codes(($this->preview)([])))->toBe([['ADJUSTMENT_PERCENT_INVALID', 'percent']]);

    ($this->preview)(['percent' => '5', 'procedure_ids' => [$this->semPreco->value]])->assertUnprocessable()->assertJsonPath('code', 'ADJUSTMENT_EMPTY');
});

test('RN-CAT-007: confirming saves every line, as the user left it, and is one entry of the audit log', function (): void {
    $response = ($this->apply)(['percent' => '10', 'items' => [
        ['procedure_id' => $this->resina->value, 'before_cents' => 3335, 'after_cents' => 3669],
        ['procedure_id' => $this->canal->value, 'before_cents' => 50001, 'after_cents' => 55000],
    ]]);

    $response->assertOk()->assertJsonPath('data', ['table_id' => $this->table->value, 'percent' => '10.00', 'adjusted' => 2]);
    expect(($this->stored)())->toEqualCanonicalizing([
        $this->resina->value => 3669,
        $this->selante->value => 0,
        $this->clareamento->value => 20000,
        $this->canal->value => 55000,
    ]);

    $audit = InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', 'catalog.prices_adjusted')->sole());
    $metadata = json_decode($audit->metadata, true);
    expect($audit->subject_id)->toBe($this->table->value)
        ->and($audit->subject_type)->toBe('catalog.price_table')
        ->and($metadata)->toMatchArray(['table' => 'Odonto Saúde', 'percent' => '10.00', 'procedures' => 2])
        ->and(json_decode($metadata['items'], true))->toBe([
            ['procedure_id' => $this->resina->value, 'before_cents' => 3335, 'after_cents' => 3669],
            ['procedure_id' => $this->canal->value, 'before_cents' => 50001, 'after_cents' => 55000],
        ]);
});

test('RN-CAT-018: if a price changed since the preview, or lost it, nothing is saved and a new preview is asked', function (): void {
    $before = ($this->stored)();
    CatalogInput::price($this->clinic, $this->table, $this->canal, 50100);

    ($this->apply)(['percent' => '10', 'items' => [
        ['procedure_id' => $this->resina->value, 'before_cents' => 3335, 'after_cents' => 3669],
        ['procedure_id' => $this->canal->value, 'before_cents' => 50001, 'after_cents' => 55001],
    ]])->assertConflict()->assertJsonPath('code', 'ADJUSTMENT_STALE');

    ($this->apply)(['percent' => '10', 'items' => [
        ['procedure_id' => $this->semPreco->value, 'before_cents' => 0, 'after_cents' => 0],
    ]])->assertConflict()->assertJsonPath('code', 'ADJUSTMENT_STALE');

    expect(($this->stored)())->toBe([...$before, $this->canal->value => 50100]);
});

test('RN-CAT-018: every problem of the lines comes at once', function (): void {
    $codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->assertUnprocessable()->json('violations'));

    expect($codes(($this->apply)(['percent' => '10', 'items' => [
        ['procedure_id' => $this->resina->value, 'before_cents' => 3335, 'after_cents' => -1],
        ['procedure_id' => 'abc', 'before_cents' => 1],
        ['procedure_id' => $this->resina->value, 'before_cents' => 3335, 'after_cents' => 3669],
    ]])))->toBe([
        ['PRICE_INVALID', 'items.0.after_cents'],
        ['UUID_INVALID', 'items.1.procedure_id'],
        ['PRICE_INVALID', 'items.1.after_cents'],
    ])->and($codes(($this->apply)(['percent' => '10', 'items' => [
        ['procedure_id' => $this->resina->value, 'before_cents' => 3335, 'after_cents' => 3669],
        ['procedure_id' => $this->resina->value, 'before_cents' => 3335, 'after_cents' => 3669],
    ]])))->toBe([['ADJUSTMENT_ITEM_DUPLICATED', 'items.1.procedure_id']])
        ->and($codes(($this->apply)(['percent' => 'dez'])))->toBe([['ADJUSTMENT_PERCENT_INVALID', 'percent'], ['ADJUSTMENT_EMPTY', 'items']]);
});
