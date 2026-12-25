<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\Catalog\Application\Prices\SetProcedurePrice;
use OdontoApp\Catalog\Application\Procedures\ListProcedures;
use OdontoApp\Catalog\Infrastructure\Persistence\PostgresPriceRepository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * Prices of the procedures by price table (RN-CAT-003, 004, 015, 020, D-086).
 * Maria Teles is the titular; Rafael Couto is a Professional who will lose
 * catalog.manage.
 */

mutates(SetProcedurePrice::class, ListProcedures::class, PostgresPriceRepository::class);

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
    $this->insurance = CatalogInput::insuranceTable($this->clinic, 'Odonto Saúde');
    $group = CatalogInput::group($this->clinic, 'Dentística');
    $this->resina = CatalogInput::procedure($this->clinic, $group, 'Restauração em resina');
    $this->selante = CatalogInput::procedure($this->clinic, $group, 'Aplicação de selante');
    $this->set = fn (Uuid $table, Uuid $procedure, mixed $cents) => $this->putJson("/api/v1/price-tables/{$table->value}/prices/{$procedure->value}", ['price_cents' => $cents]);
    $this->prices = fn (Uuid $table): array => array_map(
        static fn (array $procedure): array => [$procedure['name'], $procedure['price_cents']],
        $this->getJson("/api/v1/procedures?table_id={$table->value}")->assertOk()->json('data'),
    );
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->get());
});

test('RN-CAT-003: a procedure has its own price in each table; the list of a table shows them, and null where there is none (RN-CAT-015)', function (): void {
    ($this->set)($this->particular, $this->resina, 18000)->assertOk()->assertJsonPath('data', [
        'table_id' => $this->particular->value, 'procedure_id' => $this->resina->value, 'price_cents' => 18000,
    ]);
    ($this->set)($this->insurance, $this->resina, 9500)->assertOk();
    ($this->set)($this->insurance, $this->selante, 0)->assertOk();
    $this->putJson("/api/v1/users/{$this->rafael->value}/permissions", ['permissions' => []])->assertNoContent();
    ($this->as)($this->rafael);

    expect(($this->prices)($this->particular))->toBe([['Aplicação de selante', null], ['Restauração em resina', 18000]])
        ->and(($this->prices)($this->insurance))->toBe([['Aplicação de selante', 0], ['Restauração em resina', 9500]])
        ->and($this->getJson('/api/v1/procedures')->assertOk()->json('data.0'))->not->toHaveKey('price_cents');
});

test('RN-CAT-015: a price is changed or taken away, and each change is audited with the price before', function (): void {
    ($this->set)($this->particular, $this->resina, 18000)->assertOk();
    ($this->set)($this->particular, $this->resina, 19990)->assertOk();
    ($this->set)($this->particular, $this->resina, null)->assertOk()->assertJsonPath('data.price_cents', null);

    expect(($this->prices)($this->particular))->toBe([['Aplicação de selante', null], ['Restauração em resina', null]])
        ->and(($this->audits)('catalog.price_changed')->map(static fn ($audit): array => json_decode($audit->metadata, true))->all())->toEqualCanonicalizing([
            ['table_id' => $this->particular->value, 'table' => 'Particular', 'price_cents' => 18000, 'price_cents_before' => null],
            ['table_id' => $this->particular->value, 'table' => 'Particular', 'price_cents' => 19990, 'price_cents_before' => 18000],
            ['table_id' => $this->particular->value, 'table' => 'Particular', 'price_cents' => null, 'price_cents_before' => 19990],
        ]);
});

test('RN-CAT-004: a price goes from R$ 0,00 to R$ 9.999.999,99, in whole cents', function (): void {
    ($this->set)($this->particular, $this->resina, -1)->assertUnprocessable()->assertJsonPath('violations.0', [
        'field' => 'price_cents', 'code' => 'PRICE_INVALID', 'message' => 'O preço vai de R$ 0,00 a R$ 9.999.999,99.',
    ]);
    ($this->set)($this->particular, $this->resina, 1_000_000_000)->assertUnprocessable()->assertJsonPath('violations.0.code', 'PRICE_INVALID');
    ($this->set)($this->particular, $this->resina, 12.5)->assertUnprocessable();
    $this->putJson("/api/v1/price-tables/{$this->particular->value}/prices/{$this->resina->value}", [])->assertUnprocessable();
    ($this->set)($this->particular, $this->resina, 999_999_999)->assertOk();
});

test('RN-CAT-016: a removed procedure, another clinic\'s table or an unknown one has no price to set or list', function (): void {
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'outra@example.com');
    $foreign = CatalogInput::insuranceTable($other['clinic'], 'Odonto Saúde');
    $this->deleteJson("/api/v1/procedures/{$this->selante->value}", ['version' => 1])->assertNoContent();

    ($this->set)($this->particular, $this->selante, 100)->assertNotFound()->assertJsonPath('code', 'PROCEDURE_NOT_FOUND');
    ($this->set)($foreign, $this->resina, 100)->assertNotFound()->assertJsonPath('code', 'PRICE_TABLE_NOT_FOUND');
    $this->getJson("/api/v1/procedures?table_id={$foreign->value}")->assertNotFound()->assertJsonPath('code', 'PRICE_TABLE_NOT_FOUND');
});

test('RN-CAT-013: removing a health insurance table removes its prices', function (): void {
    ($this->set)($this->insurance, $this->resina, 9500)->assertOk();
    ($this->set)($this->particular, $this->resina, 18000)->assertOk();

    $this->deleteJson("/api/v1/price-tables/{$this->insurance->value}", ['version' => 1])->assertNoContent();

    expect(InTenant::run($this->clinic, static fn () => DB::table('catalog.procedure_prices')->pluck('price_cents')->all()))->toBe([18000]);
});

test('RN-CAT-020: without catalog.manage no price changes', function (): void {
    $this->putJson("/api/v1/users/{$this->rafael->value}/permissions", ['permissions' => []])->assertNoContent();
    ($this->as)($this->rafael);

    ($this->set)($this->particular, $this->resina, 100)->assertForbidden();
    expect(($this->prices)($this->particular))->toBe([['Aplicação de selante', null], ['Restauração em resina', null]]);
});
