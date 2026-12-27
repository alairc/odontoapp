<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresClinicPatients;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Who a receipt is made out to, read by Receivables through the Patients
 * contract (RN-FIN-016, D-088). Today is 2026-12-24 in São Paulo.
 */

mutates(PostgresClinicPatients::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->clinic = IdentityInput::account()['clinic'];
    $this->mariana = AppointmentInput::patient($this->clinic);
    $this->payer = fn (Uuid $patient, ?Uuid $clinic = null) => InTenant::run($clinic ?? $this->clinic, fn () => app(ClinicPatients::class)->receiptPayer($patient, $this->clock->today()));
    $this->update = fn (array $values) => InTenant::run($this->clinic, fn () => DB::table('patients.patients')->where('patient_id', $this->mariana->value)->update($values));
});

test('RN-FIN-016: the payer is the patient, with the CPF formatted; without birth date there is no guardian', function (): void {
    ($this->update)(['cpf' => '39053344705', 'guardian_name' => 'Juliana Prado', 'guardian_cpf' => '11144477735']);

    expect(($this->payer)($this->mariana))->toBe(['name' => 'Mariana Lopes', 'cpf' => '390.533.447-05', 'minor' => false, 'guardian_name' => null, 'guardian_cpf' => null]);
});

test('RN-FIN-016: a patient who turns 18 today is no longer a minor; the day before, the guardian comes', function (): void {
    ($this->update)(['birth_date' => '2008-12-24', 'guardian_name' => 'Juliana Prado', 'guardian_cpf' => '11144477735']);
    expect(($this->payer)($this->mariana))->toMatchArray(['cpf' => null, 'minor' => false, 'guardian_name' => null]);

    ($this->update)(['birth_date' => '2008-12-25']);
    expect(($this->payer)($this->mariana))->toMatchArray(['minor' => true, 'guardian_name' => 'Juliana Prado', 'guardian_cpf' => '111.444.777-35']);
});

test('RN-PAC-030: a removed patient, an unknown one or another clinic\'s has no payer', function (): void {
    $other = IdentityInput::account(ClinicInput::cnpj(2), 'rafael.couto@outra.example')['clinic'];
    $theirs = AppointmentInput::patient($other, 'Paciente da Outra');

    expect(($this->payer)($theirs))->toBeNull()
        ->and(($this->payer)(Uuid::generate($this->clock)))->toBeNull();

    expect(($this->payer)($this->mariana))->not->toBeNull();
    ($this->update)(['removed_at' => '2026-12-24 12:00:00+00', 'removed_by' => Uuid::generate($this->clock)->value]);
    expect(($this->payer)($this->mariana))->toBeNull();
});
