<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Clinics\Application\ClinicData\ClinicDataView;
use OdontoApp\Clinics\Application\ClinicData\GetClinicData;
use OdontoApp\Clinics\Application\ClinicData\UpdateClinicData;
use OdontoApp\Clinics\Domain\ValueObject\ClinicProfile;
use OdontoApp\Clinics\Interfaces\Http\Controllers\ClinicDataController;
use OdontoApp\Clinics\Interfaces\Http\Controllers\UpdateClinicDataController;
use OdontoApp\Clinics\Interfaces\Http\Requests\UpdateClinicDataRequest;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * The clinic data in the application (RN-IAM-007, D-044): everyone in the
 * clinic reads it; only the titular changes the trade name, the phone, the
 * commercial address and the time zone. The contractor stays with the backoffice.
 */

mutates(
    ClinicProfile::class,
    ClinicDataView::class,
    GetClinicData::class,
    UpdateClinicData::class,
    ClinicDataController::class,
    UpdateClinicDataController::class,
    UpdateClinicDataRequest::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-15 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->titular = $this->account['user'];
    $this->collaborator = IdentityInput::collaboratorOf($this->clinic, $this->titular);
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    $this->valid = [
        'trade_name' => 'Clínica Sorriso Vivo',
        'commercial_phone' => '(11) 3000-1234',
        'time_zone' => 'America/Manaus',
        'commercial_address' => ClinicInput::address(['street' => 'Rua Nova', 'number' => '45', 'complement' => null, 'city' => 'Manaus', 'state' => 'AM', 'cep' => '69005-010']),
    ];
    $this->update = fn (array $data): TestResponse => $this->putJson('/api/v1/clinic', $data);
    $this->audit = fn (string $action): array => InTenant::run($this->clinic, fn (): array => DB::table('shared.audit_log')->where('action', $action)->get()->all());
});

test('RN-IAM-007: everyone in the clinic reads its data; only the titular sees it as editable', function (): void {
    ($this->as)($this->collaborator);

    $this->getJson('/api/v1/clinic')
        ->assertOk()
        ->assertJsonPath('data.trade_name', 'Clínica Sorriso')
        ->assertJsonPath('data.time_zone', 'America/Sao_Paulo')
        ->assertJsonPath('data.commercial_address.street', 'Avenida Central')
        ->assertJsonPath('data.commercial_address.complement', null)
        ->assertJsonPath('data.contractor.type', 'company')
        ->assertJsonPath('data.contractor.legal_name', 'Clínica Sorriso Exemplo Ltda.')
        ->assertJsonPath('data.contractor.fiscal_address.street', 'Rua das Acácias')
        ->assertJsonPath('data.editable', false);

    ($this->as)($this->titular);
    $this->getJson('/api/v1/clinic')->assertOk()->assertJsonPath('data.editable', true);
});

test('RN-IAM-007: the titular changes trade name, phone, commercial address and time zone; the contract stays', function (): void {
    ($this->as)($this->titular);

    ($this->update)($this->valid)->assertNoContent();

    $data = $this->getJson('/api/v1/clinic')->assertOk()->json('data');

    expect($data['trade_name'])->toBe('Clínica Sorriso Vivo')
        ->and($data['time_zone'])->toBe('America/Manaus')
        ->and($data['commercial_address']['city'])->toBe('Manaus')
        ->and($data['commercial_address']['state'])->toBe('AM')
        ->and($data['commercial_address']['complement'])->toBeNull()
        ->and($data['contractor']['fiscal_address']['street'])->toBe('Rua das Acácias')
        ->and($data['contractor']['invoice_email'])->toBe('financeiro@sorriso.example')
        ->and(($this->audit)('clinics.profile_updated'))->toHaveCount(1);
});

test('RN-IAM-007: the clinic data comes whole: phone, every address field and the contractor document', function (): void {
    ($this->as)($this->titular);
    ($this->update)([...$this->valid, 'commercial_address' => [...$this->valid['commercial_address'], 'complement' => 'Sala 3']])->assertNoContent();

    $data = $this->getJson('/api/v1/clinic')->assertOk()->json('data');

    expect($data['commercial_phone'])->toBe('1130001234')
        ->and($data['commercial_address'])->toBe([
            'cep' => '69005010',
            'street' => 'Rua Nova',
            'number' => '45',
            'complement' => 'Sala 3',
            'district' => 'Jardim Exemplo',
            'city' => 'Manaus',
            'state' => 'AM',
        ])
        ->and($data['contractor']['document'])->toBe('11222333000181')
        ->and($data['contractor']['municipal_registration'])->toBe('1.234.567-8');
});

test('RN-IAM-007: the new name and time zone reach /me on the next request', function (): void {
    ($this->as)($this->titular);
    ($this->update)($this->valid)->assertNoContent();

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.clinic.name', 'Clínica Sorriso Vivo')
        ->assertJsonPath('meta.time_zone', 'America/Manaus');
});

test('RN-IAM-007: a user who is not the titular cannot change the data, whatever their permissions', function (): void {
    ($this->as)($this->collaborator);

    ($this->update)($this->valid)
        ->assertForbidden()
        ->assertJsonPath('code', 'CLINIC_DATA_TITULAR_ONLY')
        ->assertJsonPath('detail', 'Só o titular da conta altera os dados da clínica.');

    ($this->as)($this->titular);
    $this->getJson('/api/v1/clinic')->assertJsonPath('data.trade_name', 'Clínica Sorriso');
});

test('RN-GER-008: invalid clinic data lists every broken field at once and changes nothing', function (): void {
    ($this->as)($this->titular);

    $fields = ($this->update)([
        'trade_name' => str_repeat('a', ClinicProfile::TRADE_NAME_MAX_LENGTH + 1),
        'commercial_phone' => '123',
        'time_zone' => 'Lua/Base',
        'commercial_address' => ClinicInput::address(['cep' => '1', 'state' => 'XX']),
    ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->json('violations.*.field');

    expect($fields)->toContain('trade_name', 'commercial_phone', 'time_zone')
        ->and(array_filter($fields, fn (string $f): bool => str_starts_with($f, 'commercial_address')))->not->toBeEmpty();

    $this->getJson('/api/v1/clinic')->assertJsonPath('data.trade_name', 'Clínica Sorriso');
});

test('RN-IAM-007: a request without the fields answers 422 with all of them', function (): void {
    ($this->as)($this->titular);

    expect(($this->update)([])->assertStatus(422)->json('violations.*.field'))
        ->toBe(['trade_name', 'commercial_phone', 'time_zone', 'commercial_address']);
});

test('RN-IAM-007: logged out, the clinic data answers 401', function (): void {
    $this->getJson('/api/v1/clinic')->assertUnauthorized();
    ($this->update)($this->valid)->assertUnauthorized();
});
