<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Scheduling\Application\Appointments\AppointmentDraft;
use OdontoApp\Scheduling\Application\Appointments\AppointmentForm;
use OdontoApp\Scheduling\Application\Appointments\AppointmentSeries;
use OdontoApp\Scheduling\Application\Appointments\PreviewAppointmentSeries;
use OdontoApp\Scheduling\Application\Appointments\ScheduleAppointmentSeries;
use OdontoApp\Scheduling\Application\Appointments\SeriesDate;
use OdontoApp\Scheduling\Application\Appointments\SeriesPlan;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\PreviewAppointmentSeriesController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\ScheduleAppointmentSeriesController;
use OdontoApp\Scheduling\Interfaces\Http\Requests\AppointmentSeriesRequest;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Scheduling\GridInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Repeated bookings over HTTP: a treatment repeated with a preview, each free
 * date an independent appointment (RN-AGE-017, CA-AGE-011), and a commitment
 * repeated every day, all or nothing (RN-AGE-012, D-063, CA-AGE-005).
 * Today is Sunday, 2026-12-20, 09:00 in São Paulo; the default grid is Monday
 * to Friday, 08:00–19:00, 30 min.
 */

mutates(
    AppointmentSeries::class,
    AppointmentForm::class,
    AppointmentDraft::class,
    SeriesDate::class,
    SeriesPlan::class,
    PreviewAppointmentSeries::class,
    ScheduleAppointmentSeries::class,
    PreviewAppointmentSeriesController::class,
    ScheduleAppointmentSeriesController::class,
    AppointmentSeriesRequest::class,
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
    $this->url = fn (string $suffix = ''): string => "/api/v1/agendas/{$this->maria->value}/appointment-series{$suffix}";
    $this->preview = fn (array $body): TestResponse => $this->postJson(($this->url)('/preview'), $body);
    $this->book = fn (array $body): TestResponse => $this->postJson(($this->url)(), $body);
    $this->treatment = fn (array $repeat, array $overrides = []): array => [...AppointmentInput::treatment($this->mariana, $overrides), 'repeat' => $repeat];
    $this->commitment = static fn (array $repeat, array $overrides = []): array => [...AppointmentInput::commitment($overrides), 'repeat' => $repeat];
    $this->statuses = static fn (TestResponse $response, string $key = 'data.dates'): array => array_map(
        static fn (array $date): array => [$date['date'] ?? $date['month'], $date['status'], array_column($date['reasons'], 'code')],
        $response->json($key),
    );
    $this->stored = fn (): array => InTenant::run($this->clinic, static fn (): array => DB::table('scheduling.appointments')
        ->orderBy('starts_at')->get(['appointment_id', 'status', 'starts_at'])->map(static fn (object $row): array => [(new DateTimeImmutable($row->starts_at))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d H:i'), $row->status])->all());
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
});

test('RN-AGE-017: CA-AGE-011 — every 4 weeks, 6 times, with a conflict on the third date: the preview shows it, 5 are booked, each independent', function (): void {
    AppointmentInput::storedCommitment($this->clinic, $this->maria, $this->maria, '2027-03-01', '09:30', '10:30');
    $body = ($this->treatment)(['every' => '4_weeks', 'times' => 6]);

    $preview = ($this->preview)($body)->assertOk();
    expect(($this->statuses)($preview))->toBe([
        ['2027-01-04', 'free', []],
        ['2027-02-01', 'free', []],
        ['2027-03-01', 'skipped', ['APPOINTMENT_CONFLICT']],
        ['2027-03-29', 'free', []],
        ['2027-04-26', 'free', []],
        ['2027-05-24', 'free', []],
    ])->and($preview->json('data.to_book'))->toBe(5)
        ->and($preview->json('data.bookable'))->toBeTrue()
        ->and($preview->json('data.dates.2'))->toMatchArray(['position' => 3, 'month' => '2027-03', 'warnings' => [], 'holidays' => []])
        ->and($preview->json('data.dates.2.reasons.0'))->toMatchArray(['code' => 'APPOINTMENT_CONFLICT', 'date' => '2027-03-01', 'start' => '09:30', 'end' => '10:30'])
        ->and(($this->stored)())->toHaveCount(1);

    $booked = ($this->book)($body)->assertCreated();
    expect(array_column($booked->json('data'), 'date'))->toBe(['2027-01-04', '2027-02-01', '2027-03-29', '2027-04-26', '2027-05-24'])
        ->and(array_unique(array_column($booked->json('data'), 'status')))->toBe(['scheduled'])
        ->and(($this->statuses)($booked, 'skipped'))->toBe([['2027-03-01', 'skipped', ['APPOINTMENT_CONFLICT']]]);

    $second = $booked->json('data.1.id');
    $this->putJson("/api/v1/appointments/{$second}/status", ['version' => 1, 'status' => 'cancelled'])->assertOk();
    expect(($this->stored)())->toBe([
        ['2027-01-04 09:00', 'scheduled'],
        ['2027-02-01 09:00', 'cancelled'],
        ['2027-03-01 09:30', 'scheduled'],
        ['2027-03-29 09:00', 'scheduled'],
        ['2027-04-26 09:00', 'scheduled'],
        ['2027-05-24 09:00', 'scheduled'],
    ]);

    $audits = InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', 'scheduling.appointment_scheduled')->pluck('metadata'))
        ->map(static fn (string $metadata): array => json_decode($metadata, true))->keyBy('date');
    expect($audits)->toHaveCount(5)
        ->and($audits['2027-03-29'])->toMatchArray(['series_position' => '4', 'series_size' => '6', 'kind' => 'treatment', 'start' => '09:00']);
});

test('RN-AGE-017: a closing holiday, a block, a grid without the day and a day the month lacks skip the date; a holiday that only warns shows in the preview', function (): void {
    $this->postJson('/api/v1/clinic-holidays', ['from' => '2027-01-11', 'to' => '2027-01-11', 'name' => 'Recesso', 'blocks_agenda' => true])->assertCreated();
    $this->postJson('/api/v1/clinic-holidays', ['from' => '2027-01-18', 'to' => '2027-01-18', 'name' => 'Aniversário da cidade', 'blocks_agenda' => false])->assertCreated();
    $this->postJson("/api/v1/agendas/{$this->maria->value}/blocks", ['from' => '2027-01-25', 'start' => '08:00', 'end' => '12:00', 'reason' => 'Congresso'])->assertCreated();
    $this->putJson("/api/v1/agendas/{$this->maria->value}/working-hours", [...GridInput::of(['days' => [['weekday' => 2, 'start' => '08:00', 'end' => '19:00']]]), 'effective_from' => '2027-02-01'])->assertOk();

    $preview = ($this->preview)(($this->treatment)(['every' => 'week', 'times' => 5]))->assertOk();
    expect(($this->statuses)($preview))->toBe([
        ['2027-01-04', 'free', []],
        ['2027-01-11', 'skipped', ['HOLIDAY_BLOCKED']],
        ['2027-01-18', 'free', []],
        ['2027-01-25', 'skipped', ['SLOT_BLOCKED']],
        ['2027-02-01', 'skipped', ['OUTSIDE_WORKING_HOURS']],
    ])->and($preview->json('data.dates.2.holidays'))->toBe([['name' => 'Aniversário da cidade', 'source' => 'clinic']])
        ->and($preview->json('data.dates.1.reasons.0'))->toMatchArray(['name' => 'Recesso', 'date' => '2027-01-11'])
        ->and($preview->json('data.dates.3.reasons.0'))->toMatchArray(['reason' => 'Congresso', 'start' => '08:00', 'end' => '12:00']);

    $monthly = ($this->preview)(($this->treatment)(['every' => 'month', 'times' => 3], ['date' => '2026-12-31']))->assertOk();
    expect(($this->statuses)($monthly))->toBe([
        ['2026-12-31', 'free', []],
        ['2027-01-31', 'skipped', ['OUTSIDE_WORKING_HOURS']],
        ['2027-02', 'skipped', ['DATE_NOT_IN_MONTH']],
    ])->and($monthly->json('data.dates.2'))->toMatchArray(['date' => null, 'month' => '2027-02'])
        ->and($monthly->json('data.dates.2.reasons.0'))->toBe(['code' => 'DATE_NOT_IN_MONTH', 'message' => 'Este mês não tem o dia 31.', 'month' => '2027-02']);
});

test('RN-AGE-017: a national holiday only warns, and a date unchecked in the preview is left out (a date outside the series is ignored)', function (): void {
    $preview = ($this->preview)(($this->treatment)(['every' => 'week', 'times' => 2, 'except' => ['2027-02-01']], ['date' => '2027-11-08']))->assertOk();
    expect(($this->statuses)($preview))->toBe([['2027-11-08', 'free', []], ['2027-11-15', 'free', []]])
        ->and($preview->json('data.dates.0.holidays'))->toBe([])
        ->and($preview->json('data.dates.1.holidays'))->toBe([['name' => 'Proclamação da República', 'source' => 'national']]);

    $booked = ($this->book)(($this->treatment)(['every' => 'week', 'times' => 3, 'except' => ['2027-01-11']]))->assertCreated();
    expect(array_column($booked->json('data'), 'date'))->toBe(['2027-01-04', '2027-01-18'])
        ->and(($this->statuses)($booked, 'skipped'))->toBe([['2027-01-11', 'left_out', []]]);
});

test('RN-AGE-017: the warnings of every free date must be confirmed, as in a single booking (RN-AGE-014, RN-AGE-016)', function (): void {
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->postJson("/api/v1/agendas/{$rafael->value}/appointments", AppointmentInput::treatment($this->mariana, ['date' => '2026-12-21']))->assertCreated();
    $body = ($this->treatment)(['every' => 'week', 'times' => 2], ['date' => '2026-12-14']);

    $preview = ($this->preview)($body)->assertOk();
    expect(array_map(static fn (array $date): array => array_column($date['warnings'], 'code'), $preview->json('data.dates')))->toBe([['APPOINTMENT_IN_PAST'], ['PATIENT_DOUBLE_BOOKED']]);

    $refused = ($this->book)($body)->assertUnprocessable()->assertJsonPath('code', 'CONFIRMATION_REQUIRED');
    expect(array_column($refused->json('reasons'), 'code'))->toBe(['APPOINTMENT_IN_PAST', 'PATIENT_DOUBLE_BOOKED'])
        ->and($refused->json('reasons.1'))->toMatchArray(['professional_id' => $rafael->value, 'date' => '2026-12-21']);

    $partly = ($this->book)([...$body, 'confirmations' => ['APPOINTMENT_IN_PAST']])->assertUnprocessable();
    expect(array_column($partly->json('reasons'), 'code'))->toBe(['PATIENT_DOUBLE_BOOKED'])
        ->and(($this->stored)())->toHaveCount(1);

    ($this->book)([...$body, 'confirmations' => ['APPOINTMENT_IN_PAST', 'PATIENT_DOUBLE_BOOKED']])->assertCreated()->assertJsonCount(2, 'data');
});

test('RN-AGE-017: with no free date nothing is booked, and the answer lists why each date was skipped', function (): void {
    $this->postJson('/api/v1/clinic-holidays', ['from' => '2027-01-04', 'to' => '2027-01-11', 'name' => 'Recesso', 'blocks_agenda' => true])->assertCreated();

    $preview = ($this->preview)(($this->treatment)(['every' => 'week', 'times' => 2]))->assertOk();
    expect($preview->json('data.to_book'))->toBe(0)->and($preview->json('data.bookable'))->toBeFalse();

    $refused = ($this->book)(($this->treatment)(['every' => 'week', 'times' => 2]))->assertUnprocessable()->assertJsonPath('code', 'SERIES_WITHOUT_FREE_DATE');
    expect(array_map(static fn (array $reason): array => [$reason['code'], $reason['date']], $refused->json('reasons')))->toBe([['HOLIDAY_BLOCKED', '2027-01-04'], ['HOLIDAY_BLOCKED', '2027-01-11']])
        ->and(($this->stored)())->toBe([]);
});

test('RN-AGE-017: the form and the repetition are checked all at once', function (): void {
    expect(($this->codes)(($this->book)([...AppointmentInput::treatment($this->mariana, ['start' => '09:10']), 'repeat' => ['every' => 'year', 'times' => 13, 'except' => ['amanhã']]])->assertUnprocessable()))->toBe([
        ['TIME_OFF_SLOT', 'start'],
        ['REPEAT_INTERVAL_INVALID', 'repeat.every'],
        ['REPEAT_TIMES_INVALID', 'repeat.times'],
        ['DATE_INVALID', 'repeat.except.0'],
    ])->and(($this->codes)(($this->preview)(AppointmentInput::treatment($this->mariana))->assertUnprocessable()))->toBe([['REQUIRED', 'repeat']])
        ->and(($this->codes)(($this->preview)(($this->treatment)(['every' => 'week', 'times' => 2, 'until' => '2027-01-08']))->assertUnprocessable()))->toBe([['PROHIBITED_IF', 'repeat.until']])
        ->and(($this->codes)(($this->preview)(($this->commitment)(['until' => '2027-01-08', 'every' => 'week']))->assertUnprocessable()))->toBe([['PROHIBITED_IF', 'repeat.every']])
        ->and(($this->codes)(($this->preview)(($this->commitment)(['until' => '2027-01-08', 'except' => ['2027-01-05']]))->assertUnprocessable()))->toBe([['PROHIBITED_IF', 'repeat.except']])
        ->and(($this->codes)(($this->preview)(($this->commitment)(['until' => '2027-01-04']))->assertUnprocessable()))->toBe([['REPEAT_UNTIL_NOT_AFTER_DATE', 'repeat.until']])
        ->and(($this->codes)(($this->preview)(($this->commitment)(['until' => '2027-01-08'], ['date' => 'ontem']))->assertUnprocessable()))->toBe([['DATE_INVALID', 'date']])
        ->and(($this->stored)())->toBe([]);
});

test('RN-AGE-012: CA-AGE-005 — a commitment Monday to Friday 14:00–15:00 with a conflict on Wednesday books none of the five', function (): void {
    AppointmentInput::storedCommitment($this->clinic, $this->maria, $this->maria, '2027-01-06', '14:30', '15:30');
    $body = ($this->commitment)(['until' => '2027-01-08'], ['start' => '14:00', 'end' => '15:00']);

    $preview = ($this->preview)($body)->assertOk();
    expect(($this->statuses)($preview))->toBe([
        ['2027-01-04', 'free', []],
        ['2027-01-05', 'free', []],
        ['2027-01-06', 'conflict', ['APPOINTMENT_CONFLICT']],
        ['2027-01-07', 'free', []],
        ['2027-01-08', 'free', []],
    ])->and($preview->json('data.bookable'))->toBeFalse();

    $refused = ($this->book)($body)->assertUnprocessable()->assertJsonPath('code', 'APPOINTMENT_CONFLICT');
    expect($refused->json('reasons'))->toHaveCount(1)
        ->and($refused->json('reasons.0'))->toMatchArray(['date' => '2027-01-06', 'start' => '14:30', 'end' => '15:30'])
        ->and(($this->stored)())->toHaveCount(1);

    $booked = ($this->book)(($this->commitment)(['until' => '2027-01-08'], ['start' => '16:00', 'end' => '17:00']))->assertCreated();
    expect(array_column($booked->json('data'), 'date'))->toBe(['2027-01-04', '2027-01-05', '2027-01-06', '2027-01-07', '2027-01-08'])
        ->and(array_unique(array_column($booked->json('data'), 'description')))->toBe(['Reunião com o laboratório'])
        ->and($booked->json('skipped'))->toBe([]);
});

test('RN-AGE-012: D-063 — days without attendance and days a holiday closes are skipped; outside the hours on a day of attendance is a conflict', function (): void {
    $this->putJson("/api/v1/agendas/{$this->maria->value}/working-hours", [...GridInput::of(), 'effective_from' => '2026-12-20'])->assertOk();
    $this->postJson('/api/v1/clinic-holidays', ['from' => '2027-01-11', 'to' => '2027-01-11', 'name' => 'Recesso', 'blocks_agenda' => true])->assertCreated();

    $booked = ($this->book)(($this->commitment)(['until' => '2027-01-11'], ['date' => '2027-01-08', 'start' => '09:00', 'end' => '10:00']))->assertCreated();
    expect(array_column($booked->json('data'), 'date'))->toBe(['2027-01-09'])
        ->and(($this->statuses)($booked, 'skipped'))->toBe([
            ['2027-01-08', 'skipped', ['OUTSIDE_WORKING_HOURS']],
            ['2027-01-10', 'skipped', ['OUTSIDE_WORKING_HOURS']],
            ['2027-01-11', 'skipped', ['HOLIDAY_BLOCKED']],
        ]);

    $refused = ($this->book)(($this->commitment)(['until' => '2027-01-18'], ['date' => '2027-01-15', 'start' => '11:00', 'end' => '13:00']))->assertUnprocessable()->assertJsonPath('code', 'OUTSIDE_WORKING_HOURS');
    expect($refused->json('reasons.0'))->toMatchArray(['date' => '2027-01-16', 'start' => '11:00', 'end' => '13:00'])
        ->and($refused->json('reasons'))->toHaveCount(1)
        ->and(($this->stored)())->toHaveCount(1);
});
