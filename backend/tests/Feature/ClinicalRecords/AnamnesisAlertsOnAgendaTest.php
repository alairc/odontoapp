<?php

declare(strict_types=1);

use OdontoApp\ClinicalRecords\Application\Anamnesis\CurrentPatientAlerts;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresAnamnesisRepository;
use OdontoApp\Scheduling\Application\Agenda\AgendaPatientAlerts;
use OdontoApp\Scheduling\Application\Agenda\ViewAgenda;
use OdontoApp\Scheduling\Application\Agenda\ViewAgendasSideBySide;
use OdontoApp\Scheduling\Application\Appointments\GetAppointment;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Scheduling\GridInput;

/*
 * The anamnesis alerts on the agenda (RN-PRO-011, D-076): read by Scheduling
 * through ClinicalRecords\Contracts\PatientAlerts, from the current version,
 * and shown only to users with clinical.view (D-081). Today is Sunday,
 * 2026-12-20; the appointments are on Monday, 2027-01-04.
 */

mutates(CurrentPatientAlerts::class, AgendaPatientAlerts::class, ViewAgenda::class, ViewAgendasSideBySide::class, GetAppointment::class, PostgresAnamnesisRepository::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-20 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->mariana = AppointmentInput::patient($this->clinic);
    $this->carlos = AppointmentInput::patient($this->clinic, 'Carlos Eduardo Nunes');
    $this->ana = AppointmentInput::patient($this->clinic, 'Ana Beatriz Rocha');
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->putJson("/api/v1/agendas/{$this->maria->value}/working-hours", [...GridInput::of(), 'effective_from' => '2026-12-20'])->assertOk();
    $this->fill = fn (Uuid $patient, array $answers) => $this->postJson("/api/v1/patients/{$patient->value}/anamnesis", ['answers' => $answers, 'declared' => true])->assertCreated();
    $this->treatment = fn (Uuid $patient, string $start, string $end): string => AppointmentInput::storedTreatment($this->clinic, $this->maria, $patient, $this->maria, AppointmentInput::MONDAY, $start, $end)->value;
    $this->days = fn () => $this->getJson("/api/v1/agendas/{$this->maria->value}/days?from=2027-01-04&to=2027-01-04")->assertOk()->json('data');
    $this->side = fn () => $this->getJson("/api/v1/agendas?date=2027-01-04&professionals[]={$this->maria->value}")->assertOk()->json('data');
});

test('RN-PRO-011: the agenda brings the alerts of the current anamnesis of the patients it shows, by patient', function (): void {
    ($this->fill)($this->mariana, ['allergy' => 'yes', 'allergy_detail' => 'Penicilina']);
    $this->clock->advance('PT1M');
    ($this->fill)($this->mariana, ['allergy' => 'yes', 'allergy_detail' => 'Látex', 'pregnant' => 'yes']);
    ($this->fill)($this->carlos, ['smoker' => 'yes']);
    ($this->treatment)($this->mariana, '09:00', '10:00');
    ($this->treatment)($this->carlos, '10:00', '11:00');
    ($this->treatment)($this->ana, '11:00', '12:00');
    AppointmentInput::storedCommitment($this->clinic, $this->maria, $this->maria, AppointmentInput::MONDAY, '14:00', '15:00');

    $expected = [$this->mariana->value => ['Alergia: Látex', 'Gravidez']];

    expect(($this->days)()['patient_alerts'])->toBe($expected)
        ->and(($this->side)()['patient_alerts'])->toBe($expected);
});

test('RN-PRO-011: the detail of an appointment brings the alerts of its patient; a commitment or a patient without alerts brings none', function (): void {
    ($this->fill)($this->mariana, ['bisphosphonates' => ['zometa']]);
    $treatment = ($this->treatment)($this->mariana, '09:00', '10:00');
    $quiet = ($this->treatment)($this->carlos, '10:00', '11:00');
    $commitment = AppointmentInput::storedCommitment($this->clinic, $this->maria, $this->maria, AppointmentInput::MONDAY, '14:00', '15:00')->value;

    $this->getJson("/api/v1/appointments/{$treatment}")->assertOk()->assertJsonPath('data.patient_alerts', ['Bisfosfonato: Zometa']);
    $this->getJson("/api/v1/appointments/{$quiet}")->assertOk()->assertJsonPath('data.patient_alerts', []);
    $this->getJson("/api/v1/appointments/{$commitment}")->assertOk()->assertJsonPath('data.patient_alerts', []);
});

test('D-081: without clinical.view the agenda shows no alert at all', function (): void {
    ($this->fill)($this->mariana, ['pregnant' => 'yes']);
    $treatment = ($this->treatment)($this->mariana, '09:00', '10:00');
    $this->putJson("/api/v1/users/{$this->joana->value}/permissions", ['permissions' => ['schedule.manage']])->assertNoContent();
    ($this->as)($this->joana);

    expect(($this->days)()['patient_alerts'])->toBeNull()
        ->and(($this->side)()['patient_alerts'])->toBeNull();
    $this->getJson("/api/v1/appointments/{$treatment}")->assertOk()->assertJsonPath('data.patient_alerts', null);
});

test('RN-PRO-011: an agenda without patients brings an empty list of alerts', function (): void {
    expect(($this->days)()['patient_alerts'])->toBe([]);
});
