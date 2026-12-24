<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresClinicPatients;
use OdontoApp\Scheduling\Application\Agenda\AgendaAppointmentView;
use OdontoApp\Scheduling\Application\Agenda\SearchAgenda;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAppointmentRepository;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\SearchAgendaController;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;

/*
 * Searching an agenda by the patient's name (RN-AGE-045). Today is Sunday,
 * 2026-12-20, 09:00 in São Paulo.
 */

mutates(SearchAgenda::class, SearchAgendaController::class, AgendaAppointmentView::class, PostgresClinicPatients::class, PostgresAppointmentRepository::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-20 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->mariana = AppointmentInput::patient($this->clinic);
    $this->actingAs(CrossTenantProbe::sessionUser($this->maria));
    $this->search = fn (string $q, ?Uuid $professional = null): TestResponse => $this->getJson('/api/v1/agendas/'.($professional ?? $this->maria)->value.'/appointments?q='.rawurlencode($q));
    $this->book = fn (Uuid $professional, array $body): string => $this->postJson("/api/v1/agendas/{$professional->value}/appointments", $body)->assertCreated()->json('data.id');
    $this->found = static fn (TestResponse $response, string $group): array => array_map(
        static fn (array $item): array => [$item['date'], $item['start'], $item['patient_name'], $item['status']],
        $response->json("data.{$group}"),
    );
});

test('RN-AGE-045: the agenda is searched by the patient\'s name, without accents or case; upcoming first by date, then the past ones, latest first', function (): void {
    $marcia = AppointmentInput::patient($this->clinic, 'Márcia Prado');
    ($this->book)($this->maria, AppointmentInput::treatment($this->mariana, ['date' => '2027-01-11']));
    $cancelled = ($this->book)($this->maria, AppointmentInput::treatment($this->mariana));
    $this->putJson("/api/v1/appointments/{$cancelled}/status", ['version' => 1, 'status' => 'cancelled'])->assertOk();
    ($this->book)($this->maria, AppointmentInput::treatment($this->mariana, ['date' => '2026-12-14', 'confirmations' => ['APPOINTMENT_IN_PAST']]));
    ($this->book)($this->maria, AppointmentInput::treatment($this->mariana, ['date' => '2026-12-07', 'confirmations' => ['APPOINTMENT_IN_PAST']]));
    ($this->book)($this->maria, AppointmentInput::treatment($marcia, ['start' => '15:00', 'end' => '15:30']));
    ($this->book)($this->maria, AppointmentInput::commitment(['start' => '16:00', 'end' => '16:30', 'description' => 'Mariana do laboratório']));

    $response = ($this->search)('  MARIANA  ')->assertOk();
    expect(($this->found)($response, 'upcoming'))->toBe([
        ['2027-01-04', '09:00', 'Mariana Lopes', 'cancelled'],
        ['2027-01-11', '09:00', 'Mariana Lopes', 'scheduled'],
    ])->and(($this->found)($response, 'past'))->toBe([
        ['2026-12-14', '09:00', 'Mariana Lopes', 'scheduled'],
        ['2026-12-07', '09:00', 'Mariana Lopes', 'scheduled'],
    ])->and($response->json('data.upcoming.1'))->toMatchArray(['kind' => 'treatment', 'end' => '10:00', 'patient_id' => $this->mariana->value, 'version' => 1]);

    expect(($this->found)(($this->search)('marcia')->assertOk(), 'upcoming'))->toBe([['2027-01-04', '15:00', 'Márcia Prado', 'scheduled']])
        ->and(($this->found)(($this->search)('pra')->assertOk(), 'upcoming'))->toBe([['2027-01-04', '15:00', 'Márcia Prado', 'scheduled']]);
});

test('RN-AGE-045: only this professional\'s agenda, only active patients, and the typed % or _ are searched as themselves', function (): void {
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    ($this->book)($rafael, AppointmentInput::treatment($this->mariana));
    $paulo = AppointmentInput::patient($this->clinic, 'Paulo Andrade');
    $gone = ($this->book)($this->maria, AppointmentInput::treatment($paulo, ['start' => '11:00', 'end' => '11:30']));
    $this->putJson("/api/v1/appointments/{$gone}/status", ['version' => 1, 'status' => 'cancelled'])->assertOk();

    expect(($this->search)('Mariana')->json('data'))->toBe(['upcoming' => [], 'past' => []])
        ->and(($this->found)(($this->search)('Mariana', $rafael), 'upcoming'))->toHaveCount(1)
        ->and(($this->found)(($this->search)('Paulo'), 'upcoming'))->toHaveCount(1);

    $this->deleteJson("/api/v1/patients/{$paulo->value}")->assertNoContent();

    expect(($this->search)('Paulo')->json('data.upcoming'))->toBe([])
        ->and(($this->search)('%%%')->json('data'))->toBe(['upcoming' => [], 'past' => []])
        ->and(($this->search)('___')->json('data'))->toBe(['upcoming' => [], 'past' => []]);
});

test('RN-AGE-045: from 3 to 100 characters, spaces collapsed', function (): void {
    foreach (['ma', '  ma  ', str_repeat('a', 101), ''] as $q) {
        ($this->search)($q)->assertUnprocessable()->assertJsonPath('violations.0.code', 'AGENDA_SEARCH_LENGTH')->assertJsonPath('violations.0.field', 'q');
    }

    ($this->search)('  m   a ')->assertOk();
    ($this->search)(str_repeat('a', 100))->assertOk();
});

test('RN-AGE-048: any member searches any agenda, without a permission', function (): void {
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->putJson("/api/v1/users/{$joana->value}/permissions", ['permissions' => []])->assertNoContent();
    $this->actingAs(CrossTenantProbe::sessionUser($joana));

    ($this->search)('Mariana')->assertOk();
    ($this->search)('Mariana', $joana)->assertNotFound()->assertJsonPath('code', 'PROFESSIONAL_NOT_FOUND');
});
