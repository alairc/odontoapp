<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresClinicPatients;
use OdontoApp\Scheduling\Application\Agenda\AgendaDays;
use OdontoApp\Scheduling\Application\Agenda\ViewAgenda;
use OdontoApp\Scheduling\Application\Agenda\ViewAgendasSideBySide;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAgendaBlockRepository;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAppointmentRepository;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AgendaDaysController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AgendasSideBySideController;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Scheduling\GridInput;

/*
 * The views of the agenda: the week and the day of one professional
 * (RN-AGE-041, 043, 044) and one day of several side by side (RN-AGE-046).
 * Today is Sunday, 2026-12-20, 09:00 in São Paulo.
 */

mutates(
    AgendaDays::class,
    ViewAgenda::class,
    ViewAgendasSideBySide::class,
    AgendaDaysController::class,
    AgendasSideBySideController::class,
    PostgresClinicPatients::class,
    PostgresAppointmentRepository::class,
    PostgresAgendaBlockRepository::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-20 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->mariana = AppointmentInput::patient($this->clinic);
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->days = fn (Uuid $professional, string $from, string $to): TestResponse => $this->getJson("/api/v1/agendas/{$professional->value}/days?from={$from}&to={$to}");
    $this->side = fn (string $query): TestResponse => $this->getJson("/api/v1/agendas?{$query}");
    $this->book = fn (Uuid $professional, array $body): string => $this->postJson("/api/v1/agendas/{$professional->value}/appointments", $body)->assertCreated()->json('data.id');
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
});

test('RN-AGE-041: the week brings every day from Monday to Sunday, each marked as a day of attendance or not, with its hours and slot', function (): void {
    $this->putJson("/api/v1/agendas/{$this->maria->value}/working-hours", [...GridInput::of(), 'effective_from' => '2026-12-20'])->assertOk();

    $week = ($this->days)($this->maria, '2027-01-04', '2027-01-10')->assertOk();

    expect($week->json('data.today'))->toBe('2026-12-20')
        ->and($week->json('data.professional_id'))->toBe($this->maria->value)
        ->and(array_map(static fn (array $day): array => [$day['date'], $day['weekday'], $day['working'], $day['hours'], $day['slot_minutes']], $week->json('data.days')))->toBe([
            ['2027-01-04', 1, true, ['start' => '08:00', 'end' => '19:00'], 30],
            ['2027-01-05', 2, false, null, 30],
            ['2027-01-06', 3, false, null, 30],
            ['2027-01-07', 4, false, null, 30],
            ['2027-01-08', 5, false, null, 30],
            ['2027-01-09', 6, true, ['start' => '08:00', 'end' => '12:00'], 30],
            ['2027-01-10', 7, false, null, 30],
        ]);

    $day = ($this->days)($this->maria, '2027-01-09', '2027-01-09')->assertOk();
    expect($day->json('data.days'))->toHaveCount(1)->and($day->json('data.days.0.date'))->toBe('2027-01-09');
});

test('RN-AGE-044: a day shows the treatment with the patient and status, the commitment with its description, blocks with hours and reason, and the holidays', function (): void {
    $this->putJson("/api/v1/agendas/{$this->maria->value}/working-hours", [...GridInput::of(['weekly_blocks' => [['weekday' => 1, 'start' => '12:00'], ['weekday' => 1, 'start' => '12:30']]]), 'effective_from' => '2026-12-20'])->assertOk();
    $this->postJson("/api/v1/agendas/{$this->maria->value}/blocks", ['from' => '2027-01-04', 'start' => '16:00', 'end' => '18:00', 'reason' => 'Curso de implante'])->assertCreated();
    $this->postJson('/api/v1/clinic-holidays', ['from' => '2027-01-04', 'to' => '2027-01-04', 'name' => 'Aniversário da clínica', 'blocks_agenda' => false])->assertCreated();
    $treatment = ($this->book)($this->maria, AppointmentInput::treatment($this->mariana));
    $commitment = ($this->book)($this->maria, AppointmentInput::commitment(['start' => '10:00', 'end' => '10:30']));
    $cancelled = ($this->book)($this->maria, AppointmentInput::treatment($this->mariana, ['start' => '14:00', 'end' => '14:30']));
    $this->putJson("/api/v1/appointments/{$cancelled}/status", ['version' => 1, 'status' => 'cancelled'])->assertOk();
    $this->putJson("/api/v1/appointments/{$treatment}/reminder", ['version' => 1, 'done' => true])->assertOk();

    $day = ($this->days)($this->maria, '2027-01-04', '2027-01-04')->assertOk()->json('data.days.0');

    expect($day['closed'])->toBeFalse()
        ->and($day['holidays'])->toBe([['name' => 'Aniversário da clínica', 'source' => 'clinic', 'blocks_agenda' => false]])
        ->and($day['weekly_blocks'])->toBe([['start' => '12:00', 'end' => '13:00']])
        ->and($day['blocks'])->toHaveCount(1)
        ->and($day['blocks'][0])->toMatchArray(['start' => '16:00', 'end' => '18:00', 'reason' => 'Curso de implante'])
        ->and($day['appointments'])->toBe([
            ['id' => $treatment, 'kind' => 'treatment', 'status' => 'scheduled', 'start' => '09:00', 'end' => '10:00', 'patient_id' => $this->mariana->value, 'patient_name' => 'Mariana Lopes', 'description' => null, 'reminder_done' => true, 'version' => 2],
            ['id' => $commitment, 'kind' => 'commitment', 'status' => 'scheduled', 'start' => '10:00', 'end' => '10:30', 'patient_id' => null, 'patient_name' => null, 'description' => 'Reunião com o laboratório', 'reminder_done' => false, 'version' => 1],
            ['id' => $cancelled, 'kind' => 'treatment', 'status' => 'cancelled', 'start' => '14:00', 'end' => '14:30', 'patient_id' => $this->mariana->value, 'patient_name' => 'Mariana Lopes', 'description' => null, 'reminder_done' => false, 'version' => 2],
        ]);
});

test('RN-AGE-040: a national holiday only warns; a clinic holiday that blocks closes the day; a block of the whole day has no hours', function (): void {
    $this->postJson('/api/v1/clinic-holidays', ['from' => '2027-11-15', 'to' => '2027-11-15', 'name' => 'Recesso', 'blocks_agenda' => true])->assertCreated();
    $this->postJson("/api/v1/agendas/{$this->maria->value}/blocks", ['from' => '2027-11-16', 'reason' => 'Férias'])->assertCreated();

    $days = ($this->days)($this->maria, '2027-11-15', '2027-11-16')->assertOk()->json('data.days');

    expect($days[0]['closed'])->toBeTrue()
        ->and($days[0]['holidays'])->toBe([
            ['name' => 'Proclamação da República', 'source' => 'national', 'blocks_agenda' => false],
            ['name' => 'Recesso', 'source' => 'clinic', 'blocks_agenda' => true],
        ])
        ->and($days[1]['closed'])->toBeFalse()
        ->and($days[1]['blocks'][0])->toMatchArray(['start' => null, 'end' => null, 'reason' => 'Férias']);
});

test('RN-AGE-043: the appointments of a removed patient leave the agenda; another agenda\'s appointments are not shown', function (): void {
    $paulo = AppointmentInput::patient($this->clinic, 'Paulo Andrade');
    $gone = ($this->book)($this->maria, AppointmentInput::treatment($paulo, ['start' => '11:00', 'end' => '11:30']));
    $this->putJson("/api/v1/appointments/{$gone}/status", ['version' => 1, 'status' => 'cancelled'])->assertOk();
    ($this->book)($this->maria, AppointmentInput::treatment($this->mariana));
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    ($this->book)($rafael, AppointmentInput::commitment());

    expect(array_column(($this->days)($this->maria, '2027-01-04', '2027-01-04')->json('data.days.0.appointments'), 'patient_name'))->toBe(['Mariana Lopes', 'Paulo Andrade']);

    $this->deleteJson("/api/v1/patients/{$paulo->value}")->assertNoContent();

    expect(array_column(($this->days)($this->maria, '2027-01-04', '2027-01-04')->json('data.days.0.appointments'), 'patient_name'))->toBe(['Mariana Lopes']);
});

test('RN-AGE-041: from 1 to 31 days, the last not before the first', function (): void {
    ($this->days)($this->maria, '2027-01-01', '2027-01-31')->assertOk()->assertJsonCount(31, 'data.days');

    expect(($this->codes)(($this->days)($this->maria, '2027-01-01', '2027-02-01')->assertUnprocessable()))->toBe([['AGENDA_PERIOD_TOO_LONG', 'to']])
        ->and(($this->codes)(($this->days)($this->maria, '2027-01-05', '2027-01-04')->assertUnprocessable()))->toBe([['PERIOD_INVERTED', 'to']])
        ->and(($this->codes)($this->getJson("/api/v1/agendas/{$this->maria->value}/days?from=04/01/2027")->assertUnprocessable()))->toBe([['DATE_INVALID', 'from'], ['DATE_INVALID', 'to']]);
});

test('RN-AGE-046: CA-AGE-013 — side by side, each column follows its own grid, in the order chosen', function (): void {
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->putJson("/api/v1/agendas/{$rafael->value}/working-hours", [...GridInput::of(['days' => [['weekday' => 1, 'start' => '13:00', 'end' => '19:00']]]), 'effective_from' => '2026-12-20'])->assertOk();
    ($this->book)($rafael, AppointmentInput::treatment($this->mariana, ['start' => '14:00', 'end' => '14:30']));

    $side = ($this->side)("date=2027-01-04&professionals[]={$rafael->value}&professionals[]={$this->maria->value}&professionals[]={$rafael->value}")->assertOk();

    expect($side->json('data.today'))->toBe('2026-12-20')
        ->and($side->json('data.date'))->toBe('2027-01-04')
        ->and(array_map(static fn (array $column): array => [$column['professional_id'], $column['day']['hours'], count($column['day']['appointments'])], $side->json('data.columns')))->toBe([
            [$rafael->value, ['start' => '13:00', 'end' => '19:00'], 1],
            [$this->maria->value, ['start' => '08:00', 'end' => '19:00'], 0],
        ])
        ->and($side->json('data.columns.0.day.appointments.0'))->toMatchArray(['start' => '14:00', 'patient_name' => 'Mariana Lopes']);
});

test('RN-AGE-046: from 1 to 10 professionals, each with an agenda of this clinic', function (): void {
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $stranger = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'titular.outra@clinica.example');
    ($this->as)($this->maria);
    $many = implode('&', array_map(static fn (int $n): string => 'professionals[]=0193b4c2-0000-7000-8000-'.sprintf('%012d', $n), range(1, 11)));

    expect(($this->codes)(($this->side)('date=2027-01-04')->assertUnprocessable()))->toBe([['PROFESSIONALS_REQUIRED', 'professionals']])
        ->and(($this->codes)(($this->side)("professionals[]=abc&professionals[]={$this->maria->value}")->assertUnprocessable()))->toBe([['DATE_INVALID', 'date'], ['UUID_INVALID', 'professionals.0']])
        ->and(($this->codes)(($this->side)("date=2027-01-04&{$many}")->assertUnprocessable()))->toBe([['PROFESSIONALS_TOO_MANY', 'professionals']])
        ->and(($this->side)("date=2027-01-04&{$many}")->json('violations.0.message'))->toBe('Escolha no máximo 10 profissionais.')
        ->and(($this->side)('date=2027-01-04&'.implode('&', array_slice(explode('&', $many), 0, 10)))->assertNotFound()->json('code'))->toBe('PROFESSIONAL_NOT_FOUND');

    foreach ([$joana, $stranger['user']] as $notAnAgenda) {
        ($this->side)("date=2027-01-04&professionals[]={$this->maria->value}&professionals[]={$notAnAgenda->value}")->assertNotFound()->assertJsonPath('code', 'PROFESSIONAL_NOT_FOUND');
    }
});

test('RN-AGE-048: any member of the clinic sees the agendas, without a permission', function (): void {
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->putJson("/api/v1/users/{$joana->value}/permissions", ['permissions' => []])->assertNoContent();
    ($this->as)($joana);

    ($this->days)($this->maria, '2027-01-04', '2027-01-10')->assertOk();
    ($this->side)("date=2027-01-04&professionals[]={$this->maria->value}")->assertOk();
});
