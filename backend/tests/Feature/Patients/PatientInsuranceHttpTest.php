<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;
use OdontoApp\Catalog\Application\PriceTables\RemovePriceTable;
use OdontoApp\Patients\Application\PatientRules;
use OdontoApp\Patients\Domain\ValueObject\PatientData;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresClinicPatients;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;

/*
 * The patient's insurance (RN-PAC-008, D-046, D-086): Particular, or a price
 * table of the clinic with an optional card number; only active tables are
 * chosen, and a table inactivated later stays with the patient (RN-CAT-014).
 * A table a patient has is only inactivated (CA-CAT-007).
 */

mutates(PatientData::class, PatientRules::class, PostgresClinicPatients::class, RemovePriceTable::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-25 09:00:00', 'America/Sao_Paulo'));
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->actingAs(CrossTenantProbe::sessionUser($this->account['user']));
    $this->particular = CatalogInput::particular($this->clinic);
    $this->odonto = CatalogInput::insuranceTable($this->clinic, 'Odonto Saúde');
    $this->register = fn (array $data): TestResponse => $this->postJson('/api/v1/patients', ['name' => 'Juliana Prado', ...$data]);
    $this->show = fn (string $id): array => $this->getJson("/api/v1/patients/{$id}")->assertOk()->json('data');
    $this->insurance = fn (string $id): array => array_intersect_key(($this->show)($id), ['price_table_id' => true, 'insurance_card' => true]);
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->assertUnprocessable()->json('violations'));
    $this->inactivate = fn (Uuid $table, string $name, int $version) => $this->putJson("/api/v1/price-tables/{$table->value}", ['version' => $version, 'name' => $name, 'active' => false])->assertOk();
});

test('RN-PAC-008: a patient is Particular, or has an insurance table of the clinic and an optional card number', function (): void {
    $particular = ($this->register)([])->assertCreated()->json('data.patient_id');
    $insured = ($this->register)(['price_table_id' => $this->odonto->value, 'insurance_card' => ' 0001 2345 6789 '])->assertCreated()->json('data.patient_id');
    $noCard = ($this->register)(['price_table_id' => $this->odonto->value, 'insurance_card' => ''])->assertCreated()->json('data.patient_id');

    expect(($this->insurance)($particular))->toBe(['price_table_id' => null, 'insurance_card' => null])
        ->and(($this->insurance)($insured))->toBe(['price_table_id' => $this->odonto->value, 'insurance_card' => '0001 2345 6789'])
        ->and(($this->insurance)($noCard))->toBe(['price_table_id' => $this->odonto->value, 'insurance_card' => null]);
});

test('RN-PAC-008: choosing the Particular table, or no table, makes the patient Particular, without a card', function (): void {
    $id = ($this->register)(['price_table_id' => $this->particular->value, 'insurance_card' => '123'])->assertCreated()->json('data.patient_id');
    $card = ($this->register)(['insurance_card' => '123'])->assertCreated()->json('data.patient_id');

    expect(($this->insurance)($id))->toBe(['price_table_id' => null, 'insurance_card' => null])
        ->and(($this->insurance)($card))->toBe(['price_table_id' => null, 'insurance_card' => null]);
});

test('RN-PAC-008: the table must be an active table of the clinic, and the card has up to 30 characters', function (): void {
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'outra@example.com');
    $foreign = CatalogInput::insuranceTable($other['clinic'], 'Odonto Saúde');
    $inactive = CatalogInput::insuranceTable($this->clinic, 'Amil Dental');
    ($this->inactivate)($inactive, 'Amil Dental', 1);

    expect(($this->codes)(($this->register)(['price_table_id' => $foreign->value, 'insurance_card' => str_repeat('9', 31)])))->toBe([
        ['TEXT_TOO_LONG', 'insurance_card'],
        ['PRICE_TABLE_INVALID', 'price_table_id'],
    ])->and(($this->codes)(($this->register)(['price_table_id' => 'abc'])))->toBe([['PRICE_TABLE_INVALID', 'price_table_id']])
        ->and(($this->codes)(($this->register)(['price_table_id' => $inactive->value])))->toBe([['PRICE_TABLE_INACTIVE', 'price_table_id']]);

    ($this->register)(['price_table_id' => $this->odonto->value, 'insurance_card' => str_repeat('9', 30)])->assertCreated();
});

test('RN-CAT-014: a table inactivated later stays with the patient, who keeps it when edited, but cannot move to another inactive one', function (): void {
    $id = ($this->register)(['price_table_id' => $this->odonto->value, 'insurance_card' => '42'])->assertCreated()->json('data.patient_id');
    $amil = CatalogInput::insuranceTable($this->clinic, 'Amil Dental');
    ($this->inactivate)($this->odonto, 'Odonto Saúde', 1);
    ($this->inactivate)($amil, 'Amil Dental', 1);

    $this->putJson("/api/v1/patients/{$id}", ['name' => 'Juliana Prado Lima', 'version' => 1, 'price_table_id' => $this->odonto->value, 'insurance_card' => '43'])->assertNoContent();
    expect(($this->insurance)($id))->toBe(['price_table_id' => $this->odonto->value, 'insurance_card' => '43']);

    expect(($this->codes)($this->putJson("/api/v1/patients/{$id}", ['name' => 'Juliana Prado Lima', 'version' => 2, 'price_table_id' => $amil->value])))
        ->toBe([['PRICE_TABLE_INACTIVE', 'price_table_id']]);

    $this->putJson("/api/v1/patients/{$id}", ['name' => 'Juliana Prado Lima', 'version' => 2])->assertNoContent();
    expect(($this->insurance)($id))->toBe(['price_table_id' => null, 'insurance_card' => null]);
    expect(($this->codes)($this->putJson("/api/v1/patients/{$id}", ['name' => 'Juliana Prado Lima', 'version' => 3, 'price_table_id' => $this->odonto->value])))
        ->toBe([['PRICE_TABLE_INACTIVE', 'price_table_id']]);
});

test('CA-CAT-007: removing a table a patient has fails with PRICE_TABLE_IN_USE, even a removed patient; inactivating works and the patient keeps it', function (): void {
    $id = ($this->register)(['price_table_id' => $this->odonto->value])->assertCreated()->json('data.patient_id');

    $this->deleteJson("/api/v1/price-tables/{$this->odonto->value}", ['version' => 1])
        ->assertUnprocessable()->assertJsonPath('code', 'PRICE_TABLE_IN_USE');

    ($this->inactivate)($this->odonto, 'Odonto Saúde', 1);
    expect(($this->insurance)($id)['price_table_id'])->toBe($this->odonto->value);

    $this->deleteJson("/api/v1/patients/{$id}")->assertNoContent();
    $this->deleteJson("/api/v1/price-tables/{$this->odonto->value}", ['version' => 2])
        ->assertUnprocessable()->assertJsonPath('code', 'PRICE_TABLE_IN_USE');

    $unused = CatalogInput::insuranceTable($this->clinic, 'Amil Dental');
    $this->deleteJson("/api/v1/price-tables/{$unused->value}", ['version' => 1])->assertNoContent();
});
