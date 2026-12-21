<?php

declare(strict_types=1);

use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresClinicProfessionals;
use OdontoApp\Scheduling\Application\Agenda\RemovedProfessionalAppointments;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAppointmentRepository;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\RemovedProfessionalAppointmentsController;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;

/*
 * The appointments of a removed professional (RN-AGE-047, D-065): the removal
 * is not barred, nothing is cancelled, and the future active appointments
 * show up in a warning for the front desk. Today is Sunday, 2026-12-20, 09:00
 * in São Paulo.
 */

mutates(RemovedProfessionalAppointments::class, RemovedProfessionalAppointmentsController::class, PostgresClinicProfessionals::class, PostgresAppointmentRepository::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-20 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->mariana = AppointmentInput::patient($this->clinic);
    $this->actingAs(CrossTenantProbe::sessionUser($this->maria));
    $this->book = fn (Uuid $professional, array $body): string => $this->postJson("/api/v1/agendas/{$professional->value}/appointments", $body)->assertCreated()->json('data.id');
    $this->warning = fn (): array => $this->getJson('/api/v1/removed-professional-appointments')->assertOk()->json('data');
});

test('RN-AGE-047: removing a professional with future appointments is not barred, nothing is cancelled, and the future active ones show up in the warning', function (): void {
    $past = ($this->book)($this->rui, AppointmentInput::treatment($this->mariana, ['date' => '2026-12-14', 'confirmations' => ['APPOINTMENT_IN_PAST']]));
    $next = ($this->book)($this->rui, AppointmentInput::treatment($this->mariana, ['date' => '2027-01-11']));
    $first = ($this->book)($this->rui, AppointmentInput::treatment($this->mariana));
    $meeting = ($this->book)($this->rui, AppointmentInput::commitment(['start' => '16:00', 'end' => '16:30', 'description' => 'Reunião com o laboratório']));
    $cancelled = ($this->book)($this->rui, AppointmentInput::treatment($this->mariana, ['date' => '2027-01-18']));
    $this->putJson("/api/v1/appointments/{$cancelled}/status", ['version' => 1, 'status' => 'cancelled'])->assertOk();
    ($this->book)($this->maria, AppointmentInput::treatment($this->mariana, ['start' => '11:00', 'end' => '11:30']));

    expect(($this->warning)())->toBe([]);

    $this->deleteJson("/api/v1/users/{$this->rui->value}")->assertNoContent();

    $warning = ($this->warning)();
    expect($warning)->toHaveCount(1)
        ->and($warning[0]['professional_id'])->toBe($this->rui->value)
        ->and($warning[0]['professional_name'])->toBe('Rui Almeida')
        ->and(array_map(static fn (array $item): array => [$item['id'], $item['date'], $item['start'], $item['kind'], $item['patient_name']], $warning[0]['appointments']))->toBe([
            [$first, '2027-01-04', '09:00', 'treatment', 'Mariana Lopes'],
            [$meeting, '2027-01-04', '16:00', 'commitment', null],
            [$next, '2027-01-11', '09:00', 'treatment', 'Mariana Lopes'],
        ]);

    $this->getJson("/api/v1/appointments/{$past}")->assertOk()->assertJsonPath('data.status', 'scheduled');
    $this->getJson("/api/v1/appointments/{$first}")->assertOk()->assertJsonPath('data.status', 'scheduled');
});

test('RN-AGE-047: cancelling from the warning takes the appointment out of it; reactivating the professional ends the warning', function (): void {
    $first = ($this->book)($this->rui, AppointmentInput::treatment($this->mariana));
    $next = ($this->book)($this->rui, AppointmentInput::treatment($this->mariana, ['date' => '2027-01-11']));
    $this->deleteJson("/api/v1/users/{$this->rui->value}")->assertNoContent();

    $this->putJson("/api/v1/appointments/{$first}/status", ['version' => 1, 'status' => 'cancelled', 'reason' => 'Profissional saiu da clínica'])->assertOk();

    expect(array_column(($this->warning)()[0]['appointments'], 'id'))->toBe([$next]);

    $this->postJson("/api/v1/users/{$this->rui->value}/reactivation")->assertNoContent();

    expect(($this->warning)())->toBe([]);
});

test('RN-AGE-047: a professional turned into a collaborator has no agenda, so the future appointments show up in the warning; only this clinic\'s are listed', function (): void {
    ($this->book)($this->rui, AppointmentInput::treatment($this->mariana));
    $this->putJson("/api/v1/users/{$this->rui->value}/kind", ['kind' => 'collaborator'])->assertSuccessful();

    expect(($this->warning)())->toHaveCount(1);

    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'dono@outra.example');
    $this->actingAs(CrossTenantProbe::sessionUser($other['user']));

    expect(($this->warning)())->toBe([]);
});
