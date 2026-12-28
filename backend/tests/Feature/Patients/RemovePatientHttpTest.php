<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Patients\Application\RemovePatient\RemovePatient;
use OdontoApp\Patients\Domain\Patient;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresPatientDirectory;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresPatientRepository;
use OdontoApp\Patients\Interfaces\Http\Controllers\RemovePatientController;
use OdontoApp\Receivables\Application\Accounts\PlanAccountsReader;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Reporting\FinancialScenario;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Removing a patient over HTTP (RN-PAC-030): logical, with patients.delete.
 * The patient leaves the lists and the searches and frees the CPF (T-149);
 * the record stays readable and is no longer edited (T-150).
 */

mutates(
    Patient::class,
    RemovePatient::class,
    PostgresPatientRepository::class,
    PostgresPatientDirectory::class,
    RemovePatientController::class,
    PlanAccountsReader::class,
);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-19 10:00:00', 'America/Sao_Paulo'));
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->titular = $this->account['user'];
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    $this->register = fn (array $data): string => $this->postJson('/api/v1/patients', $data)->assertCreated()->json('data.patient_id');
    $this->remove = fn (string $id): TestResponse => $this->deleteJson("/api/v1/patients/{$id}");
    $this->row = fn (string $id): ?stdClass => InTenant::run($this->clinic, fn (): ?stdClass => DB::table('patients.patients')->where('patient_id', $id)->first());
});

test('RN-PAC-030: removing is logical: the row stays, with when and by whom', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Ana Maria Souza']);

    ($this->remove)($id)->assertNoContent();

    $row = ($this->row)($id);
    expect($row)->not->toBeNull()
        ->and($row->name)->toBe('Ana Maria Souza')
        ->and($row->removed_by)->toBe($this->titular->value)
        ->and($row->version)->toBe(2)
        ->and(substr((string) $row->removed_at, 0, 19))->toBe('2026-12-19 13:00:00');
});

test('RN-PAC-030: a removed patient leaves the list, the search and the autocomplete (CA-PAC-004)', function (): void {
    ($this->as)($this->titular);
    $removed = ($this->register)(['name' => 'Mariana Lopes', 'cpf' => '529.982.247-25']);
    ($this->register)(['name' => 'Maria Teles']);

    ($this->remove)($removed)->assertNoContent();

    expect($this->getJson('/api/v1/patients')->json('data.*.name'))->toBe(['Maria Teles'])
        ->and($this->getJson('/api/v1/patients?q=mariana')->json('data'))->toBe([])
        ->and($this->getJson('/api/v1/patients?q=52998224725')->json('data'))->toBe([])
        ->and($this->getJson('/api/v1/patients/autocomplete?q=mar')->json('data.*.name'))->toBe(['Maria Teles']);
});

test('RN-PAC-030: the record of a removed patient stays readable, with removed_at (T-150, CA-PAC-004)', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Ana Maria Souza']);
    ($this->remove)($id)->assertNoContent();

    $this->getJson("/api/v1/patients/{$id}")
        ->assertOk()
        ->assertJsonPath('data.name', 'Ana Maria Souza')
        ->assertJsonPath('data.removed_at', '2026-12-19T13:00:00.000Z')
        ->assertJsonPath('data.version', 2);
});

test('RN-PAC-030: a removed patient is no longer edited (409 PATIENT_REMOVED), even with a broken form', function (array $body): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Ana Maria Souza']);
    ($this->remove)($id)->assertNoContent();

    $this->putJson("/api/v1/patients/{$id}", [...$body, 'version' => 2])
        ->assertStatus(409)
        ->assertJsonPath('code', 'PATIENT_REMOVED');
    expect(($this->row)($id)->name)->toBe('Ana Maria Souza');
})->with([
    'valid' => [['name' => 'Ana Maria Lima']],
    'broken' => [['name' => 'Ana']],
]);

test('RN-PAC-030: removing a removed patient answers 409 PATIENT_REMOVED', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Ana Maria Souza']);
    ($this->remove)($id)->assertNoContent();

    ($this->remove)($id)->assertStatus(409)->assertJsonPath('code', 'PATIENT_REMOVED');
    expect(($this->row)($id)->version)->toBe(2);
});

test('RN-PAC-003: the CPF of a removed patient is free for a new registration (T-149)', function (): void {
    ($this->as)($this->titular);
    $removed = ($this->register)(['name' => 'Ana Maria Souza', 'cpf' => '529.982.247-25']);
    ($this->remove)($removed)->assertNoContent();

    $new = ($this->register)(['name' => 'Ana Maria Souza Lima', 'cpf' => '529.982.247-25']);

    expect(($this->row)($new)->cpf)->toBe('52998224725')
        ->and(($this->row)($removed)->cpf)->toBe('52998224725');
});

test('RN-PAC-003: an active patient keeps the CPF taken even if a removed one had it', function (): void {
    ($this->as)($this->titular);
    $removed = ($this->register)(['name' => 'Ana Maria Souza', 'cpf' => '529.982.247-25']);
    ($this->remove)($removed)->assertNoContent();
    ($this->register)(['name' => 'Bruno Costa', 'cpf' => '529.982.247-25']);

    $this->postJson('/api/v1/patients', ['name' => 'Carla Mendes', 'cpf' => '529.982.247-25'])
        ->assertStatus(422)
        ->assertJsonPath('violations.0.message', 'Este CPF já é do paciente Bruno Costa.');
});

test('ADR-0004: a patient of another clinic is not removed (404)', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Ana Maria Souza']);

    $other = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'titular.outra@clinica.example');
    ($this->as)($other['user']);
    ($this->remove)($id)->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');

    expect(($this->row)($id)->removed_at)->toBeNull();
});

test('RN-IAM-020: without patients.delete the removal answers 403 and keeps the patient', function (): void {
    $collaborator = IdentityInput::collaboratorOf($this->clinic, $this->titular);
    $keys = array_values(array_diff(($this->as)($this->titular)->getJson('/api/v1/me/permissions')->json('data'), ['patients.delete']));
    $this->putJson("/api/v1/users/{$collaborator->value}/permissions", ['permissions' => $keys])->assertNoContent();
    $id = ($this->register)(['name' => 'Ana Maria Souza']);

    ($this->as)($collaborator);
    ($this->remove)($id)->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');

    expect(($this->row)($id)->removed_at)->toBeNull();
});

test('RN-PAC-030: the removal publishes patients.patient_removed.v1 and writes the audit', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Ana Maria Souza']);
    ($this->remove)($id)->assertNoContent();

    [$outbox, $audit] = InTenant::run($this->clinic, fn (): array => [
        DB::table('shared.outbox_messages')->where('event_name', 'patients.patient_removed.v1')->first(),
        DB::table('shared.audit_log')->where('action', 'patients.patient_removed')->first(),
    ]);

    expect(json_decode($outbox->payload, true))->toEqual(['patient_id' => $id, 'clinic_id' => $this->clinic->value])
        ->and($audit->subject_id)->toBe($id)
        ->and($audit->actor_id)->toBe($this->titular->value);
});

test('RN-PAC-030: the database keeps removed_at and removed_by together', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Ana Maria Souza']);

    expect(fn () => InTenant::run($this->clinic, fn () => DB::table('patients.patients')->where('patient_id', $id)->update(['removed_at' => '2026-12-19 13:00:00+00'])))
        ->toThrow(QueryException::class, 'patients_removal_check');
});

test('RN-PAC-030: logged out, the removal answers 401', function (): void {
    ($this->remove)('0193b4c2-0000-7000-8000-00000000dead')->assertUnauthorized();
});

test('RN-PAC-031: a patient with active appointments ahead is not removed; the answer lists them', function (): void {
    ($this->as)($this->titular);
    $id = ($this->register)(['name' => 'Mariana Lopes']);
    $upcoming = $this->postJson("/api/v1/agendas/{$this->titular->value}/appointments", ['kind' => 'treatment', 'patient_id' => $id, 'date' => '2027-01-04', 'start' => '09:00', 'end' => '10:00'])
        ->assertCreated()->json('data.id');
    $cancelled = $this->postJson("/api/v1/agendas/{$this->titular->value}/appointments", ['kind' => 'treatment', 'patient_id' => $id, 'date' => '2027-01-05', 'start' => '09:00', 'end' => '10:00'])
        ->assertCreated()->json('data.id');
    $this->putJson("/api/v1/appointments/{$cancelled}/status", ['version' => 1, 'status' => 'cancelled'])->assertOk();
    $this->postJson("/api/v1/agendas/{$this->titular->value}/appointments", ['kind' => 'treatment', 'patient_id' => $id, 'date' => '2026-12-18', 'start' => '09:00', 'end' => '10:00', 'confirmations' => ['APPOINTMENT_IN_PAST']])
        ->assertCreated();

    ($this->remove)($id)->assertUnprocessable()
        ->assertJsonPath('code', 'PATIENT_HAS_UPCOMING_APPOINTMENTS')
        ->assertJsonPath('reasons', [[
            'code' => 'PATIENT_HAS_UPCOMING_APPOINTMENTS',
            'message' => 'O paciente tem agendamentos futuros. Cancele ou remarque antes de excluir.',
            'appointment_id' => $upcoming,
            'professional_id' => $this->titular->value,
            'date' => '2027-01-04',
            'start' => '09:00',
            'end' => '10:00',
        ]]);
    expect(($this->row)($id)->removed_at)->toBeNull();

    $this->putJson("/api/v1/appointments/{$upcoming}/status", ['version' => 1, 'status' => 'cancelled'])->assertOk();
    ($this->remove)($id)->assertNoContent();
});

test('RN-PAC-031: a patient with open installments is not removed; the answer has one reason per plan, without values', function (): void {
    $clock = new FrozenClock('2026-11-25 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $clock);
    $rui = IdentityInput::professionalOf($this->clinic, $this->titular);
    ($this->as)($this->titular);
    $mariana = AppointmentInput::patient($this->clinic);
    $juliana = AppointmentInput::patient($this->clinic, 'Juliana Prado');
    $plans = FinancialScenario::run($this, $clock, $this->clinic, $this->titular, $rui, $mariana, $juliana);
    $reason = static fn (string $plan, string $number, string $count): array => ['code' => 'PATIENT_HAS_OPEN_INSTALLMENTS', 'message' => "O plano {$number} tem {$count} em aberto.", 'plan_id' => $plans[$plan], 'plan_number' => $number];

    // Partly paid, reversed and never paid installments are open; those of a settled (B) or cancelled (E) plan are not.
    $answer = ($this->remove)($mariana->value)->assertUnprocessable()
        ->assertJsonPath('code', 'PATIENT_HAS_OPEN_INSTALLMENTS')
        ->assertJsonPath('detail', 'O paciente tem parcelas em aberto. Receba as parcelas ou cancele o plano antes de excluir.')
        ->assertJsonPath('reasons', [$reason('A', '2026-001', '3 parcelas'), $reason('C', '2026-003', '2 parcelas')]);
    expect($answer->getContent())->not->toContain('R$')
        ->and(($this->row)($mariana->value)->removed_at)->toBeNull();
    ($this->remove)($juliana->value)->assertUnprocessable()
        ->assertJsonPath('reasons', [$reason('D', '2026-004', '2 parcelas')]);

    // An appointment ahead comes first, and the installments with it.
    $appointment = $this->postJson("/api/v1/agendas/{$this->titular->value}/appointments", ['kind' => 'treatment', 'patient_id' => $juliana->value, 'date' => '2027-01-04', 'start' => '09:00', 'end' => '10:00'])->assertCreated()->json('data.id');
    $both = ($this->remove)($juliana->value)->assertUnprocessable()->assertJsonPath('code', 'PATIENT_HAS_UPCOMING_APPOINTMENTS');
    expect(array_column($both->json('reasons'), 'code'))->toBe(['PATIENT_HAS_UPCOMING_APPOINTMENTS', 'PATIENT_HAS_OPEN_INSTALLMENTS']);
    $this->putJson("/api/v1/appointments/{$appointment}/status", ['version' => 1, 'status' => 'cancelled'])->assertOk();

    // One installment to go still holds the patient; once everything is received, they go.
    foreach ($this->getJson("/api/v1/treatment-plans/{$plans['D']}/installments")->json('data.installments') as $index => $installment) {
        $this->postJson("/api/v1/treatment-plans/{$plans['D']}/installments/{$installment['id']}/payments", ['paid_on' => '2026-12-27', 'payment_method' => 'pix', 'amount_cents' => $index === 0 ? 7500 : 6500])->assertCreated();

        if ($index === 0) {
            ($this->remove)($juliana->value)->assertUnprocessable()->assertJsonPath('reasons', [$reason('D', '2026-004', '1 parcela')]);
        }
    }

    ($this->remove)($juliana->value)->assertNoContent();
});
