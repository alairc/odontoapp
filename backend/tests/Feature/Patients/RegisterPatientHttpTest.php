<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresClinicProfessionals;
use OdontoApp\Patients\Application\PatientRules;
use OdontoApp\Patients\Application\RegisterPatient\RegisterPatient;
use OdontoApp\Patients\Domain\Patient;
use OdontoApp\Patients\Domain\ValueObject\PatientData;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresPatientRepository;
use OdontoApp\Patients\Interfaces\Http\Controllers\RegisterPatientController;
use OdontoApp\Patients\Interfaces\Http\Requests\PatientRequest;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * Registering a patient over HTTP (PRD-002 §2.1): only the name is required,
 * the CPF is unique per clinic and the reference dentist is a professional of
 * the clinic. The event and the audit entry go in the same transaction.
 */

mutates(
    Patient::class,
    PatientRules::class,
    RegisterPatient::class,
    PostgresPatientRepository::class,
    PostgresClinicProfessionals::class,
    RegisterPatientController::class,
    PatientRequest::class,
);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-18 09:00:00', 'America/Sao_Paulo'));
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->titular = $this->account['user'];
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    $this->register = fn (array $data): TestResponse => $this->postJson('/api/v1/patients', $data);
    $this->row = fn (string $id, ?Uuid $clinic = null): ?stdClass => InTenant::run($clinic ?? $this->clinic, fn (): ?stdClass => DB::table('patients.patients')->where('patient_id', $id)->first());
});

test('RN-PAC-002: a patient with only the name is registered (CA-PAC-001)', function (): void {
    ($this->as)($this->titular);

    $id = ($this->register)(['name' => 'Ana Maria'])->assertCreated()->json('data.patient_id');
    $row = ($this->row)($id);

    expect($row->name)->toBe('Ana Maria')
        ->and($row->clinic_id)->toBe($this->clinic->value)
        ->and($row->cpf)->toBeNull()
        ->and($row->version)->toBe(1);
});

test('RN-PAC-001: a name of 3 letters fails with NAME_TOO_SHORT (CA-PAC-001)', function (): void {
    ($this->as)($this->titular);

    ($this->register)(['name' => 'Ana'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonPath('violations.0.field', 'name')
        ->assertJsonPath('violations.0.code', 'NAME_TOO_SHORT');
});

test('RN-PAC-002: the whole record is kept, as digits where the rules say so', function (): void {
    $dentist = IdentityInput::professionalOf($this->clinic, $this->titular);
    ($this->as)($this->titular);

    $id = ($this->register)([
        'name' => 'Pedro Mendes',
        'cpf' => '529.982.247-25',
        'birth_date' => '2015-05-10',
        'gender' => 'male',
        'marital_status' => 'single',
        'rg' => '12.345.678-9',
        'profession' => 'Estudante',
        'email' => 'pedro.mendes@exemplo.com',
        'mobile' => '(11) 98765-4321',
        'phone' => '(11) 3456-7890',
        'referral' => 'Indicação da Dra. Maria Teles',
        'address' => ['cep' => '01310-100', 'street' => 'Avenida Paulista', 'number' => '1000', 'complement' => 'ap. 12', 'district' => 'Bela Vista', 'city' => 'São Paulo', 'state' => 'SP'],
        'reference_dentist_id' => $dentist->value,
        'guardian' => ['name' => 'Carla Mendes', 'cpf' => '390.533.447-05', 'relationship' => 'Mãe'],
    ])->assertCreated()->json('data.patient_id');

    expect((array) ($this->row)($id))->toMatchArray([
        'cpf' => '52998224725',
        'birth_date' => '2015-05-10',
        'gender' => 'male',
        'marital_status' => 'single',
        'mobile' => '11987654321',
        'phone' => '1134567890',
        'cep' => '01310100',
        'state' => 'SP',
        'reference_dentist_id' => $dentist->value,
        'guardian_name' => 'Carla Mendes',
        'guardian_cpf' => '39053344705',
        'guardian_relationship' => 'Mãe',
    ]);
});

test('RN-PAC-003: a CPF already used in the clinic fails naming the patient; another clinic accepts it (CA-PAC-002)', function (): void {
    ($this->as)($this->titular);
    ($this->register)(['name' => 'Ana Maria Souza', 'cpf' => '529.982.247-25'])->assertCreated();

    ($this->register)(['name' => 'Outra Pessoa', 'cpf' => '52998224725'])
        ->assertStatus(422)
        ->assertJsonPath('violations.0.field', 'cpf')
        ->assertJsonPath('violations.0.code', 'PATIENT_CPF_DUPLICATED')
        ->assertJsonPath('violations.0.message', 'Este CPF já é do paciente Ana Maria Souza.');

    $other = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'titular.outra@clinica.example');
    ($this->as)($other['user']);
    ($this->register)(['name' => 'Ana Maria Souza', 'cpf' => '529.982.247-25'])->assertCreated();
});

test('RN-PAC-003: a duplicated CPF comes with the other broken fields at once (RN-GER-008)', function (): void {
    ($this->as)($this->titular);
    ($this->register)(['name' => 'Ana Maria Souza', 'cpf' => '529.982.247-25'])->assertCreated();

    $fields = ($this->register)(['name' => 'Ana', 'cpf' => '529.982.247-25', 'mobile' => '123'])
        ->assertStatus(422)
        ->json('violations.*.code');

    expect($fields)->toBe(['NAME_TOO_SHORT', 'PHONE_INVALID', 'PATIENT_CPF_DUPLICATED']);
});

test('RN-PAC-003: the database refuses a second patient with the CPF in the clinic, whatever the use case checked', function (): void {
    InTenant::run($this->clinic, function (): void {
        $repository = app(PostgresPatientRepository::class);
        $clock = app(Clock::class);
        $data = fn (string $name) => PatientData::fromInput(['name' => $name, 'cpf' => '529.982.247-25'], $clock->today());

        $repository->add(Patient::register(Uuid::generate($clock), $this->clinic, $data('Ana Maria Souza'), Uuid::generate($clock), $clock->now()));

        expect(fn () => $repository->add(Patient::register(Uuid::generate($clock), $this->clinic, $data('Outra Pessoa'), Uuid::generate($clock), $clock->now())))
            ->toThrow(DomainException::class, 'Há dados inválidos');
    });
});

test('RN-PAC-009: the reference dentist is an active professional of the clinic', function (string $who): void {
    $other = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'titular.outra@clinica.example');
    $candidates = [
        'collaborator' => fn (): Uuid => IdentityInput::collaboratorOf($this->clinic, $this->titular),
        'professional of another clinic' => fn (): Uuid => IdentityInput::professionalOf($other['clinic'], $other['user'], 'rui.outra@clinica.example'),
        'unknown' => fn (): Uuid => new Uuid('0193b4c2-0000-7000-8000-00000000dead'),
    ];
    $dentist = $candidates[$who]();
    ($this->as)($this->titular);

    ($this->register)(['name' => 'Ana Maria', 'reference_dentist_id' => $dentist->value])
        ->assertStatus(422)
        ->assertJsonPath('violations.0.field', 'reference_dentist_id')
        ->assertJsonPath('violations.0.code', 'REFERENCE_DENTIST_INVALID');
})->with(['collaborator', 'professional of another clinic', 'unknown']);

test('RN-PAC-009: a removed professional is no longer a reference dentist', function (): void {
    $dentist = IdentityInput::professionalOf($this->clinic, $this->titular);
    ($this->as)($this->titular);
    $this->deleteJson("/api/v1/users/{$dentist->value}")->assertNoContent();

    ($this->register)(['name' => 'Ana Maria', 'reference_dentist_id' => $dentist->value])
        ->assertStatus(422)
        ->assertJsonPath('violations.0.code', 'REFERENCE_DENTIST_INVALID');
});

test('ADR-0004: a clinic_id in the body is ignored: the patient belongs to the clinic of the user', function (): void {
    $other = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'titular.outra@clinica.example');
    ($this->as)($this->titular);

    $id = ($this->register)(['name' => 'Ana Maria', 'clinic_id' => $other['clinic']->value])->assertCreated()->json('data.patient_id');

    expect(($this->row)($id)->clinic_id)->toBe($this->clinic->value)
        ->and(($this->row)($id, $other['clinic']))->toBeNull();
});

test('RN-IAM-020: without patients.manage the registration answers 403 and saves nothing', function (): void {
    $collaborator = IdentityInput::collaboratorOf($this->clinic, $this->titular);
    $keys = array_values(array_diff(($this->as)($this->titular)->getJson('/api/v1/me/permissions')->json('data'), ['patients.manage']));
    $this->putJson("/api/v1/users/{$collaborator->value}/permissions", ['permissions' => $keys])->assertNoContent();

    ($this->as)($collaborator);
    ($this->register)(['name' => 'Ana Maria'])->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');

    expect(InTenant::run($this->clinic, fn (): int => DB::table('patients.patients')->count()))->toBe(0);
});

test('RN-PAC-002: the registration publishes patients.patient_registered.v1 with the masked CPF and writes the audit', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Ana Maria Souza', 'cpf' => '529.982.247-25', 'mobile' => '(11) 98765-4321', 'birth_date' => '1990-04-02'])
        ->assertCreated()
        ->json('data.patient_id');

    [$outbox, $audit] = InTenant::run($this->clinic, fn (): array => [
        DB::table('shared.outbox_messages')->where('event_name', 'patients.patient_registered.v1')->first(),
        DB::table('shared.audit_log')->where('action', 'patients.patient_registered')->first(),
    ]);

    // jsonb keeps its own key order: compare the content, not the order.
    expect(json_decode($outbox->payload, true))->toEqual([
        'patient_id' => $id,
        'clinic_id' => $this->clinic->value,
        'name' => 'Ana Maria Souza',
        'mobile' => '11987654321',
        'masked_cpf' => '***.982.247-**',
        'birth_date' => '1990-04-02',
    ])
        ->and($audit->subject_id)->toBe($id)
        ->and($audit->actor_id)->toBe($this->titular->value);
});

test('RN-PAC-002: logged out, the registration answers 401', function (): void {
    ($this->register)(['name' => 'Ana Maria'])->assertUnauthorized();
});
