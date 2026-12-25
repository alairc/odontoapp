<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Patients\Application\GetPatient\GetPatient;
use OdontoApp\Patients\Application\GetPatient\PatientView;
use OdontoApp\Patients\Application\UpdatePatient\UpdatePatient;
use OdontoApp\Patients\Domain\Patient;
use OdontoApp\Patients\Domain\ValueObject\PatientData;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresPatientRepository;
use OdontoApp\Patients\Interfaces\Http\Controllers\PatientController;
use OdontoApp\Patients\Interfaces\Http\Controllers\UpdatePatientController;
use OdontoApp\Patients\Interfaces\Http\Requests\UpdatePatientRequest;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * Seeing and editing a patient over HTTP (PRD-002 §2.1 and RN-PAC-023): the
 * record shows the basic data with the age and the guardian warning; editing
 * follows the registration rules, with the version the user saw.
 */

mutates(
    Patient::class,
    GetPatient::class,
    PatientView::class,
    UpdatePatient::class,
    PostgresPatientRepository::class,
    PatientController::class,
    UpdatePatientController::class,
    UpdatePatientRequest::class,
);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-18 09:00:00', 'America/Sao_Paulo'));
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->titular = $this->account['user'];
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    $this->register = fn (array $data): string => $this->postJson('/api/v1/patients', $data)->assertCreated()->json('data.patient_id');
    $this->show = fn (string $id): TestResponse => $this->getJson("/api/v1/patients/{$id}");
    $this->update = fn (string $id, array $data): TestResponse => $this->putJson("/api/v1/patients/{$id}", $data);
});

test('RN-PAC-023: the record shows the basic data of the patient, as the form edits it', function (): void {
    $dentist = IdentityInput::professionalOf($this->clinic, $this->titular);
    ($this->as)($this->titular);
    $id = ($this->register)([
        'name' => 'Pedro Mendes',
        'cpf' => '529.982.247-25',
        'birth_date' => '1990-04-02',
        'gender' => 'male',
        'marital_status' => 'married',
        'rg' => '12.345.678-9',
        'profession' => 'Professor',
        'email' => 'pedro.mendes@exemplo.com',
        'mobile' => '(11) 98765-4321',
        'phone' => '(11) 3456-7890',
        'referral' => 'Indicação da Dra. Maria Teles',
        'address' => ['cep' => '01310-100', 'street' => 'Avenida Paulista', 'number' => '1000', 'complement' => 'ap. 12', 'district' => 'Bela Vista', 'city' => 'São Paulo', 'state' => 'SP'],
        'reference_dentist_id' => $dentist->value,
    ]);

    ($this->show)($id)->assertOk()->assertExactJson(['data' => [
        'patient_id' => $id,
        'name' => 'Pedro Mendes',
        'cpf' => '52998224725',
        'birth_date' => '1990-04-02',
        'age' => 36,
        'gender' => 'male',
        'marital_status' => 'married',
        'rg' => '12.345.678-9',
        'profession' => 'Professor',
        'email' => 'pedro.mendes@exemplo.com',
        'mobile' => '11987654321',
        'phone' => '1134567890',
        'referral' => 'Indicação da Dra. Maria Teles',
        'address' => ['cep' => '01310100', 'street' => 'Avenida Paulista', 'number' => '1000', 'complement' => 'ap. 12', 'district' => 'Bela Vista', 'city' => 'São Paulo', 'state' => 'SP'],
        'reference_dentist_id' => $dentist->value,
        'guardian' => null,
        'guardian_missing' => false,
        'price_table_id' => null,
        'insurance_card' => null,
        'version' => 1,
        'registered_at' => '2026-12-18T12:00:00.000Z',
        'updated_at' => '2026-12-18T12:00:00.000Z',
        'removed_at' => null,
    ]]);
});

test('RN-PAC-006: the age is calculated on the clinic\'s today, not typed', function (): void {
    // 23:30 of the 17th in São Paulo is already the 18th in UTC: the birthday is tomorrow.
    $this->app->instance(Clock::class, new FrozenClock('2026-12-17 23:30:00', 'America/Sao_Paulo'));
    ($this->as)($this->titular);

    $tomorrow = ($this->register)(['name' => 'Ana Maria Souza', 'birth_date' => '2008-12-18']);
    $today = ($this->register)(['name' => 'Bruno Costa', 'birth_date' => '2008-12-17']);

    ($this->show)($tomorrow)->assertJsonPath('data.age', 17);
    ($this->show)($today)->assertJsonPath('data.age', 18);
});

test('RN-PAC-011: a minor without the guardian\'s name shows the warning; with it, does not', function (): void {
    ($this->as)($this->titular);
    $without = ($this->register)(['name' => 'Lucas Prado', 'birth_date' => '2015-05-10']);
    $with = ($this->register)(['name' => 'Laura Prado', 'birth_date' => '2015-05-10', 'guardian' => ['name' => 'Juliana Prado', 'relationship' => 'Mãe']]);
    $adult = ($this->register)(['name' => 'Juliana Prado', 'birth_date' => '1985-01-20']);

    ($this->show)($without)->assertJsonPath('data.guardian_missing', true)->assertJsonPath('data.guardian', null);
    ($this->show)($with)->assertJsonPath('data.guardian_missing', false)
        ->assertJsonPath('data.guardian', ['name' => 'Juliana Prado', 'cpf' => null, 'relationship' => 'Mãe']);
    ($this->show)($adult)->assertJsonPath('data.guardian_missing', false);
});

test('RN-PAC-023: any member of the clinic sees a patient, even without patients.manage', function (): void {
    $collaborator = IdentityInput::collaboratorOf($this->clinic, $this->titular);
    $keys = array_values(array_diff(($this->as)($this->titular)->getJson('/api/v1/me/permissions')->json('data'), ['patients.manage', 'patients.delete']));
    $this->putJson("/api/v1/users/{$collaborator->value}/permissions", ['permissions' => $keys])->assertNoContent();
    $id = ($this->register)(['name' => 'Ana Maria Souza']);

    ($this->as)($collaborator);
    ($this->show)($id)->assertOk()->assertJsonPath('data.name', 'Ana Maria Souza');
});

test('ADR-0004: a patient of another clinic, or unknown, is not found (404)', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Ana Maria Souza']);

    $other = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'titular.outra@clinica.example');
    ($this->as)($other['user']);
    ($this->show)($id)->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
    ($this->update)($id, ['name' => 'Ana Maria Lima', 'version' => 1])->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
    ($this->show)('0193b4c2-0000-7000-8000-00000000dead')->assertNotFound();

    ($this->as)($this->titular);
    ($this->show)($id)->assertJsonPath('data.name', 'Ana Maria Souza');
});

test('RN-PAC-002: editing replaces the record with what was sent and adds one to the version', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Ana Maria Souza', 'cpf' => '529.982.247-25', 'email' => 'ana@exemplo.com', 'address' => ['city' => 'Santos', 'state' => 'SP']]);
    $this->app->instance(Clock::class, new FrozenClock('2026-12-19 10:30:00', 'America/Sao_Paulo'));

    ($this->update)($id, ['name' => 'Ana Maria Lima', 'cpf' => '529.982.247-25', 'mobile' => '(13) 99876-5432', 'version' => 1])->assertNoContent();

    ($this->show)($id)
        ->assertJsonPath('data.name', 'Ana Maria Lima')
        ->assertJsonPath('data.cpf', '52998224725')
        ->assertJsonPath('data.mobile', '13998765432')
        ->assertJsonPath('data.email', null)
        ->assertJsonPath('data.address.city', null)
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.registered_at', '2026-12-18T12:00:00.000Z')
        ->assertJsonPath('data.updated_at', '2026-12-19T13:30:00.000Z');
});

test('RN-PAC-001: editing checks the same rules as the registration, all at once', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Ana Maria Souza']);

    $codes = ($this->update)($id, ['name' => 'Ana', 'mobile' => '123', 'birth_date' => '2030-01-01', 'version' => 1])
        ->assertStatus(422)
        ->json('violations.*.code');

    expect($codes)->toBe(['NAME_TOO_SHORT', 'BIRTH_DATE_IN_FUTURE', 'PHONE_INVALID']);
    ($this->show)($id)->assertJsonPath('data.name', 'Ana Maria Souza')->assertJsonPath('data.version', 1);
});

test('RN-PAC-003: the patient keeps their own CPF; another patient\'s CPF fails naming who has it', function (): void {
    ($this->as)($this->titular);
    ($this->register)(['name' => 'Ana Maria Souza', 'cpf' => '529.982.247-25']);
    $id = ($this->register)(['name' => 'Bruno Costa', 'cpf' => '390.533.447-05']);

    ($this->update)($id, ['name' => 'Bruno Costa Lima', 'cpf' => '390.533.447-05', 'version' => 1])->assertNoContent();
    ($this->update)($id, ['name' => 'Bruno Costa Lima', 'cpf' => '52998224725', 'version' => 2])
        ->assertStatus(422)
        ->assertJsonPath('violations.0.field', 'cpf')
        ->assertJsonPath('violations.0.code', 'PATIENT_CPF_DUPLICATED')
        ->assertJsonPath('violations.0.message', 'Este CPF já é do paciente Ana Maria Souza.');
});

test('RN-PAC-003: the database refuses an edit that takes another patient\'s CPF, whatever the use case checked', function (): void {
    ($this->as)($this->titular);
    ($this->register)(['name' => 'Ana Maria Souza', 'cpf' => '529.982.247-25']);
    $id = ($this->register)(['name' => 'Bruno Costa']);

    InTenant::run($this->clinic, function () use ($id): void {
        $repository = app(PostgresPatientRepository::class);
        $clock = app(Clock::class);
        $patient = $repository->get(new Uuid($id));
        $data = PatientData::fromInput(['name' => 'Bruno Costa', 'cpf' => '529.982.247-25'], $clock->today());
        $patient->update($data, Uuid::generate($clock), $clock->now());

        expect(fn () => $repository->save($patient))->toThrow(DomainException::class, 'Há dados inválidos');
    });
});

test('RN-PAC-011: the guardian is dropped when the edit makes the patient an adult', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Laura Prado', 'birth_date' => '2015-05-10', 'guardian' => ['name' => 'Juliana Prado']]);

    ($this->update)($id, ['name' => 'Laura Prado', 'birth_date' => '2000-05-10', 'guardian' => ['name' => 'Juliana Prado'], 'version' => 1])->assertNoContent();

    ($this->show)($id)->assertJsonPath('data.guardian', null)->assertJsonPath('data.guardian_missing', false);
});

test('ADR-0002: editing an older version answers 409 and keeps the newer record', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Ana Maria Souza']);
    ($this->update)($id, ['name' => 'Ana Maria Lima', 'version' => 1])->assertNoContent();

    ($this->update)($id, ['name' => 'Ana Maria Rocha', 'version' => 1])
        ->assertStatus(409)
        ->assertJsonPath('code', 'VERSION_CONFLICT');

    ($this->show)($id)->assertJsonPath('data.name', 'Ana Maria Lima')->assertJsonPath('data.version', 2);
});

test('ADR-0002: the edit without the version is refused (422)', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Ana Maria Souza']);

    ($this->update)($id, ['name' => 'Ana Maria Lima'])->assertStatus(422)->assertJsonPath('violations.0.field', 'version');
});

test('ADR-0001: a repository save over an older version is a conflict', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Ana Maria Souza']);

    InTenant::run($this->clinic, function () use ($id): void {
        $repository = app(PostgresPatientRepository::class);
        $clock = app(Clock::class);
        $first = $repository->get(new Uuid($id));
        $second = $repository->get(new Uuid($id));
        $first->update($first->data(), Uuid::generate($clock), $clock->now());
        $repository->save($first);
        $second->update($second->data(), Uuid::generate($clock), $clock->now());

        expect($first->version())->toBe(2)
            ->and(fn () => $repository->save($second))->toThrow(DomainException::class, 'alterado por outra pessoa');
    });
});

test('RN-IAM-020: without patients.manage the edit answers 403 and changes nothing', function (): void {
    $collaborator = IdentityInput::collaboratorOf($this->clinic, $this->titular);
    $keys = array_values(array_diff(($this->as)($this->titular)->getJson('/api/v1/me/permissions')->json('data'), ['patients.manage']));
    $this->putJson("/api/v1/users/{$collaborator->value}/permissions", ['permissions' => $keys])->assertNoContent();
    $id = ($this->register)(['name' => 'Ana Maria Souza']);

    ($this->as)($collaborator);
    ($this->update)($id, ['name' => 'Ana Maria Lima', 'version' => 1])->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');

    ($this->as)($this->titular);
    ($this->show)($id)->assertJsonPath('data.name', 'Ana Maria Souza');
});

test('RN-PAC-002: the edit publishes patients.patient_updated.v1 with the masked CPF and writes the audit', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Ana Maria Souza']);

    ($this->update)($id, ['name' => 'Ana Maria Lima', 'cpf' => '529.982.247-25', 'mobile' => '(11) 98765-4321', 'birth_date' => '1990-04-02', 'version' => 1])->assertNoContent();

    [$outbox, $audit] = InTenant::run($this->clinic, fn (): array => [
        DB::table('shared.outbox_messages')->where('event_name', 'patients.patient_updated.v1')->first(),
        DB::table('shared.audit_log')->where('action', 'patients.patient_updated')->first(),
    ]);

    expect(json_decode($outbox->payload, true))->toEqual([
        'patient_id' => $id,
        'clinic_id' => $this->clinic->value,
        'name' => 'Ana Maria Lima',
        'mobile' => '11987654321',
        'masked_cpf' => '***.982.247-**',
        'birth_date' => '1990-04-02',
    ])
        ->and($audit->subject_id)->toBe($id)
        ->and($audit->actor_id)->toBe($this->titular->value);
});

test('RN-PAC-023: logged out, seeing and editing answer 401', function (): void {
    ($this->show)('0193b4c2-0000-7000-8000-00000000dead')->assertUnauthorized();
    ($this->update)('0193b4c2-0000-7000-8000-00000000dead', ['name' => 'Ana Maria', 'version' => 1])->assertUnauthorized();
});
