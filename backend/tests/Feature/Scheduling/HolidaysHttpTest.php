<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Scheduling\Application\Holidays\CreateClinicHoliday;
use OdontoApp\Scheduling\Application\Holidays\HolidayCalendar;
use OdontoApp\Scheduling\Application\Holidays\HolidayView;
use OdontoApp\Scheduling\Application\Holidays\ListClinicHolidays;
use OdontoApp\Scheduling\Application\Holidays\ListHolidays;
use OdontoApp\Scheduling\Application\Holidays\RemoveClinicHoliday;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresClinicHolidayRepository;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\ClinicHolidaysController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\CreateClinicHolidayController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\HolidaysController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\RemoveClinicHolidayController;
use OdontoApp\Scheduling\Interfaces\Http\Requests\ClinicHolidayRequest;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Holidays (RN-AGE-040, D-061): national ones worked out by the system, only
 * a warning, and the clinic's own, which may close every agenda. Today is
 * Sunday, 2026-12-20, 09:00 in São Paulo.
 */

mutates(
    HolidayCalendar::class,
    HolidayView::class,
    ListHolidays::class,
    ListClinicHolidays::class,
    CreateClinicHoliday::class,
    RemoveClinicHoliday::class,
    PostgresClinicHolidayRepository::class,
    HolidaysController::class,
    ClinicHolidaysController::class,
    CreateClinicHolidayController::class,
    RemoveClinicHolidayController::class,
    ClinicHolidayRequest::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-20 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->mariana = AppointmentInput::patient($this->clinic);
    $this->actingAs(CrossTenantProbe::sessionUser($this->maria));
    $this->holiday = fn (array $body): TestResponse => $this->postJson('/api/v1/clinic-holidays', $body);
    $this->book = fn (array $body, ?string $professional = null): TestResponse => $this->postJson('/api/v1/agendas/'.($professional ?? $this->maria->value).'/appointments', $body);
});

test('RN-AGE-040: the holidays of a period come day by day, national first, with the clinic\'s own (D-061)', function (): void {
    $recess = ($this->holiday)(['from' => '2026-12-31', 'to' => '2027-01-02', 'name' => 'Recesso', 'blocks_agenda' => true])->assertCreated()->json('data.id');

    expect($this->getJson('/api/v1/holidays?from=2026-12-24&to=2027-01-01')->assertOk()->json('data'))->toBe([
        ['date' => '2026-12-25', 'name' => 'Natal', 'source' => 'national', 'blocks_agenda' => false, 'holiday_id' => null],
        ['date' => '2026-12-31', 'name' => 'Recesso', 'source' => 'clinic', 'blocks_agenda' => true, 'holiday_id' => $recess],
        ['date' => '2027-01-01', 'name' => 'Confraternização Universal', 'source' => 'national', 'blocks_agenda' => false, 'holiday_id' => null],
        ['date' => '2027-01-01', 'name' => 'Recesso', 'source' => 'clinic', 'blocks_agenda' => true, 'holiday_id' => $recess],
    ]);
});

test('RN-AGE-040: a period to list holidays has valid dates, in order, of at most 366 days', function (): void {
    $codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));

    expect($codes($this->getJson('/api/v1/holidays')->assertUnprocessable()))->toBe([['DATE_INVALID', 'from'], ['DATE_INVALID', 'to']])
        ->and($codes($this->getJson('/api/v1/holidays?from=2027-01-02&to=2027-01-01')->assertUnprocessable()))->toBe([['PERIOD_INVERTED', 'to']])
        ->and($codes($this->getJson('/api/v1/holidays?from=02/01/2027&to=2027-01-05')->assertUnprocessable()))->toBe([['DATE_INVALID', 'from']])
        ->and($codes($this->getJson('/api/v1/holidays?from=2027-01-01&to=2028-01-02')->assertUnprocessable()))->toBe([['PERIOD_TOO_LONG', 'to']])
        ->and($this->getJson('/api/v1/holidays?from=2027-01-01&to=2028-01-02')->json('violations.0.message'))->toBe('Consulte no máximo 366 dias de cada vez.');

    $this->getJson('/api/v1/holidays?from=2027-01-01&to=2028-01-01')->assertOk()->assertJsonCount(11, 'data');
    $this->getJson('/api/v1/holidays?from=2027-01-04&to=2027-01-04')->assertOk()->assertExactJson(['data' => []]);
});

test('RN-AGE-040: a holiday that closes the agenda refuses appointments on every agenda; one that only warns does not', function (): void {
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    $id = ($this->holiday)(['from' => '2027-01-04', 'name' => 'Recesso', 'blocks_agenda' => true])->assertCreated()->json('data.id');
    ($this->holiday)(['from' => '2027-01-05', 'name' => 'Padroeira', 'blocks_agenda' => false])->assertCreated();

    ($this->book)(AppointmentInput::treatment($this->mariana))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'HOLIDAY_BLOCKED')
        ->assertJsonPath('detail', 'A agenda está fechada neste feriado.')
        ->assertJsonPath('reasons', [[
            'code' => 'HOLIDAY_BLOCKED',
            'message' => 'A agenda está fechada neste feriado.',
            'holiday_id' => $id,
            'date' => '2027-01-04',
            'name' => 'Recesso',
        ]]);
    ($this->book)(AppointmentInput::commitment(), $rafael->value)->assertJsonPath('code', 'HOLIDAY_BLOCKED');
    ($this->book)(AppointmentInput::commitment(['date' => '2027-01-05']))->assertCreated();
    ($this->book)(AppointmentInput::commitment(['date' => '2027-04-21']))->assertCreated();
});

test('RN-AGE-040: closing the agenda over active appointments keeps them and lists those of every agenda (as RN-AGE-023)', function (): void {
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    $mine = ($this->book)(AppointmentInput::treatment($this->mariana))->assertCreated()->json('data.id');
    $his = ($this->book)(AppointmentInput::commitment(['start' => '14:00', 'end' => '14:30']), $rafael->value)->assertCreated()->json('data.id');
    $cancelled = ($this->book)(AppointmentInput::commitment(['start' => '11:00', 'end' => '11:30']))->assertCreated()->json('data.id');
    $this->putJson("/api/v1/appointments/{$cancelled}/status", ['version' => 1, 'status' => 'cancelled'])->assertOk();
    ($this->book)(AppointmentInput::commitment(['date' => '2027-01-05']))->assertCreated();

    ($this->holiday)(['from' => '2027-01-04', 'name' => 'Padroeira', 'blocks_agenda' => false])->assertCreated()->assertJsonPath('affected', []);
    $response = ($this->holiday)(['from' => '2027-01-04', 'name' => 'Recesso', 'blocks_agenda' => true])->assertCreated();

    expect($response->json('data'))->toBe(['id' => $response->json('data.id'), 'from' => '2027-01-04', 'to' => '2027-01-04', 'name' => 'Recesso', 'blocks_agenda' => true])
        ->and($response->json('affected'))->toBe([
            [
                'id' => $mine,
                'professional_id' => $this->maria->value,
                'kind' => 'treatment',
                'patient_id' => $this->mariana->value,
                'patient_name' => 'Mariana Lopes',
                'description' => null,
                'date' => '2027-01-04',
                'start' => '09:00',
                'end' => '10:00',
                'status' => 'scheduled',
                'problems' => ['HOLIDAY_BLOCKED'],
            ],
            [
                'id' => $his,
                'professional_id' => $rafael->value,
                'kind' => 'commitment',
                'patient_id' => null,
                'patient_name' => null,
                'description' => 'Reunião com o laboratório',
                'date' => '2027-01-04',
                'start' => '14:00',
                'end' => '14:30',
                'status' => 'scheduled',
                'problems' => ['HOLIDAY_BLOCKED'],
            ],
        ]);

    $this->getJson("/api/v1/appointments/{$mine}")->assertJsonPath('data.status', 'scheduled');
    $audit = InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', 'scheduling.clinic_holiday_created')->orderBy('occurred_at')->get()->last());
    expect(json_decode($audit->metadata, true))->toBe(['to' => '2027-01-04', 'from' => '2027-01-04', 'blocks_agenda' => true]);
});

test('RN-AGE-040: every broken field of a clinic holiday comes back at once', function (): void {
    $codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));

    expect($codes(($this->holiday)(['from' => '2026-12-19', 'to' => '2026-12-18', 'blocks_agenda' => false])->assertUnprocessable()))->toBe([
        ['TEXT_REQUIRED', 'name'],
        ['HOLIDAY_DATES_INVERTED', 'to'],
        ['HOLIDAY_IN_PAST', 'from'],
    ])
        ->and($codes(($this->holiday)(['from' => '2027-01-04', 'to' => '2028-01-05', 'name' => 'Recesso', 'blocks_agenda' => true])->assertUnprocessable()))->toBe([['HOLIDAY_TOO_LONG', 'to']]);

    ($this->holiday)(['from' => '2027-01-04', 'name' => 'Recesso'])->assertUnprocessable()->assertJsonPath('violations.0.field', 'blocks_agenda');
});

test('RN-AGE-040: the clinic holidays not over yet are listed by start, and a removed one opens the agenda again', function (): void {
    $later = ($this->holiday)(['from' => '2027-02-01', 'name' => 'Carnaval da cidade', 'blocks_agenda' => false])->assertCreated()->json('data.id');
    $first = ($this->holiday)(['from' => '2027-01-04', 'name' => 'Recesso', 'blocks_agenda' => true])->assertCreated()->json('data.id');
    ($this->holiday)(['from' => '2026-12-21', 'name' => 'Ontem', 'blocks_agenda' => true])->assertCreated();

    $this->clock->setTo('2026-12-22 08:00:00');
    expect(array_column($this->getJson('/api/v1/clinic-holidays')->assertOk()->json('data'), 'id'))->toBe([$first, $later]);

    $this->deleteJson("/api/v1/clinic-holidays/{$first}")->assertNoContent();
    ($this->book)(AppointmentInput::commitment())->assertCreated();
    $this->deleteJson("/api/v1/clinic-holidays/{$first}")->assertNotFound()->assertJsonPath('code', 'HOLIDAY_NOT_FOUND');
    expect(InTenant::run($this->clinic, static fn (): int => DB::table('shared.audit_log')->where('action', 'scheduling.clinic_holiday_removed')->count()))->toBe(1);
});

test('RN-AGE-048: anyone sees the holidays; creating and removing them requires schedule.configure', function (): void {
    $id = ($this->holiday)(['from' => '2027-01-04', 'name' => 'Recesso', 'blocks_agenda' => true])->assertCreated()->json('data.id');
    $juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $granted = array_values(array_diff($this->getJson('/api/v1/me/permissions')->json('data'), ['schedule.configure', 'schedule.manage']));
    $this->putJson("/api/v1/users/{$juliana->value}/permissions", ['permissions' => $granted])->assertNoContent();

    $this->actingAs(CrossTenantProbe::sessionUser($juliana));
    $this->getJson('/api/v1/clinic-holidays')->assertOk()->assertJsonPath('data.0.id', $id);
    $this->getJson('/api/v1/holidays?from=2027-01-04&to=2027-01-04')->assertOk()->assertJsonPath('data.0.holiday_id', $id);
    ($this->holiday)(['from' => '2027-01-05', 'name' => 'Outro', 'blocks_agenda' => false])->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'schedule.configure');
    $this->deleteJson("/api/v1/clinic-holidays/{$id}")->assertForbidden();
});

test('ADR-0004: a clinic does not see the holidays of another one', function (): void {
    ($this->holiday)(['from' => '2027-01-04', 'name' => 'Recesso', 'blocks_agenda' => true])->assertCreated();
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'dono@outra.example');

    $this->actingAs(CrossTenantProbe::sessionUser($other['user']));
    $this->getJson('/api/v1/clinic-holidays')->assertOk()->assertExactJson(['data' => []]);
    $this->getJson('/api/v1/holidays?from=2027-01-04&to=2027-01-04')->assertOk()->assertExactJson(['data' => []]);
});
