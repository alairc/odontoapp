<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresClinicPatients;
use OdontoApp\Scheduling\Application\Appointments\AppointmentChecks;
use OdontoApp\Scheduling\Application\Appointments\AppointmentView;
use OdontoApp\Scheduling\Application\Appointments\GetAppointment;
use OdontoApp\Scheduling\Application\Appointments\ScheduleAppointment;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAppointmentRepository;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AppointmentController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\ScheduleAppointmentController;
use OdontoApp\Scheduling\Interfaces\Http\Requests\ScheduleAppointmentRequest;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Scheduling\GridInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Booking treatments and commitments over HTTP (RN-AGE-003 to 016, 020, 048).
 * Today is Sunday, 2026-12-20, 09:00 in São Paulo; Monday 2027-01-04 is inside
 * the default grid (08:00–19:00, 30 min).
 */

mutates(
    ScheduleAppointment::class,
    AppointmentChecks::class,
    GetAppointment::class,
    AppointmentView::class,
    PostgresAppointmentRepository::class,
    PostgresClinicPatients::class,
    ScheduleAppointmentController::class,
    AppointmentController::class,
    ScheduleAppointmentRequest::class,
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
    $this->book = fn (Uuid $professional, array $body): TestResponse => $this->postJson("/api/v1/agendas/{$professional->value}/appointments", $body);
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->count = fn (): int => InTenant::run($this->clinic, static fn (): int => DB::table('scheduling.appointments')->count());
});

test('RN-AGE-011: a treatment for an active patient is booked as scheduled, audited and readable', function (): void {
    ($this->as)($this->maria);

    $response = ($this->book)($this->maria, AppointmentInput::treatment($this->mariana, ['note' => '  Trazer   exames ']))->assertCreated();
    $id = $response->json('data.id');

    expect($response->json('data'))->toBe([
        'id' => $id,
        'professional_id' => $this->maria->value,
        'kind' => 'treatment',
        'patient_id' => $this->mariana->value,
        'description' => null,
        'note' => 'Trazer exames',
        'date' => '2027-01-04',
        'start' => '09:00',
        'end' => '10:00',
        'status' => 'scheduled',
        'reminder' => null,
        'status_history' => [],
        'version' => 1,
    ]);
    $this->getJson("/api/v1/appointments/{$id}")->assertOk()->assertExactJson(['data' => [...$response->json('data'), 'people' => [], 'patient_alerts' => []]]);

    $row = InTenant::run($this->clinic, static fn () => DB::table('scheduling.appointments')->sole());
    expect(new DateTimeImmutable($row->starts_at))->toEqual(new DateTimeImmutable('2027-01-04 12:00:00+00:00'))
        ->and(new DateTimeImmutable($row->ends_at))->toEqual(new DateTimeImmutable('2027-01-04 13:00:00+00:00'));

    $audit = InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', 'scheduling.appointment_scheduled')->sole());
    expect($audit->actor_id)->toBe($this->maria->value)
        ->and($audit->subject_id)->toBe($id)
        ->and(json_decode($audit->metadata, true))->toMatchArray(['kind' => 'treatment', 'date' => '2027-01-04', 'start' => '09:00', 'end' => '10:00', 'confirmations' => '']);
});

test('RN-AGE-011: a treatment needs a patient, active and of this clinic', function (): void {
    $removed = AppointmentInput::patient($this->clinic, 'Paulo Andrade');
    ($this->as)($this->maria);
    $this->deleteJson("/api/v1/patients/{$removed->value}")->assertNoContent();
    $otherClinic = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'titular.outra@clinica.example');
    $stranger = AppointmentInput::patient($otherClinic['clinic'], 'Helena Prado');
    ($this->as)($this->maria);

    foreach ([$removed, $stranger, new Uuid('0193b4c2-0000-7000-8000-00000000dead')] as $patient) {
        expect(($this->codes)(($this->book)($this->maria, AppointmentInput::treatment($patient))->assertUnprocessable()))->toBe([['PATIENT_NOT_FOUND', 'patient_id']]);
    }

    expect(($this->codes)(($this->book)($this->maria, AppointmentInput::treatment($this->mariana, ['patient_id' => null]))->assertUnprocessable()))->toBe([['PATIENT_REQUIRED', 'patient_id']])
        ->and(($this->codes)(($this->book)($this->maria, AppointmentInput::treatment($this->mariana, ['patient_id' => 'abc']))->assertUnprocessable()))->toBe([['UUID_INVALID', 'patient_id']])
        ->and(($this->count)())->toBe(0);
});

test('RN-AGE-012: a commitment has a description of up to 300 characters and no patient', function (): void {
    ($this->as)($this->maria);

    ($this->book)($this->maria, AppointmentInput::commitment())->assertCreated()
        ->assertJsonPath('data.kind', 'commitment')->assertJsonPath('data.description', 'Reunião com o laboratório')->assertJsonPath('data.patient_id', null);

    expect(($this->codes)(($this->book)($this->maria, AppointmentInput::commitment(['description' => ' ', 'start' => '10:00', 'end' => '10:30']))->assertUnprocessable()))->toBe([['TEXT_REQUIRED', 'description']])
        ->and(($this->codes)(($this->book)($this->maria, AppointmentInput::commitment(['description' => str_repeat('a', 301), 'start' => '10:00', 'end' => '10:30']))->assertUnprocessable()))->toBe([['TEXT_TOO_LONG', 'description']]);
    ($this->book)($this->maria, AppointmentInput::commitment(['patient_id' => $this->mariana->value, 'start' => '10:00', 'end' => '10:30']))->assertUnprocessable();
    ($this->book)($this->maria, AppointmentInput::treatment($this->mariana, ['description' => 'Limpeza', 'start' => '10:00', 'end' => '10:30']))->assertUnprocessable();
    expect(($this->count)())->toBe(1);
});

test('RN-AGE-015: the note has up to 300 characters', function (): void {
    ($this->as)($this->maria);

    expect(($this->codes)(($this->book)($this->maria, AppointmentInput::commitment(['note' => str_repeat('b', 301)]))->assertUnprocessable()))->toBe([['TEXT_TOO_LONG', 'note']]);
    ($this->book)($this->maria, AppointmentInput::commitment(['note' => str_repeat('b', 300)]))->assertCreated();
});

test('RN-AGE-003: start and end fall on the slots of the grid, and the end comes after the start', function (): void {
    ($this->as)($this->maria);

    expect(($this->codes)(($this->book)($this->maria, AppointmentInput::commitment(['start' => '09:10', 'end' => '09:45']))->assertUnprocessable()))->toBe([['TIME_OFF_SLOT', 'start'], ['TIME_OFF_SLOT', 'end']])
        ->and(($this->codes)(($this->book)($this->maria, AppointmentInput::commitment(['start' => '10:00', 'end' => '09:00']))->assertUnprocessable()))->toBe([['APPOINTMENT_END_BEFORE_START', 'end']]);

    $this->putJson("/api/v1/agendas/{$this->maria->value}/working-hours", ['effective_from' => '2027-01-04', ...GridInput::of(['slot_minutes' => 15])])->assertOk();
    ($this->book)($this->maria, AppointmentInput::commitment(['start' => '09:15', 'end' => '09:45']))->assertCreated();
});

test('RN-AGE-005: an appointment starts and ends on the same day; it cannot run past midnight', function (): void {
    ($this->as)($this->maria);

    expect(($this->codes)(($this->book)($this->maria, AppointmentInput::commitment(['start' => '18:30', 'end' => '00:00']))->assertUnprocessable()))->toBe([['APPOINTMENT_END_BEFORE_START', 'end']])
        ->and(($this->codes)(($this->book)($this->maria, AppointmentInput::commitment(['start' => '18:30', 'end' => '24:00']))->assertUnprocessable()))->toBe([['TIME_INVALID', 'end']]);
});

test('RN-GER-008: every broken field of the form comes back at once', function (): void {
    ($this->as)($this->maria);

    $response = ($this->book)($this->maria, ['kind' => 'exam', 'date' => '04/01/2027', 'start' => '9h', 'end' => '10:00', 'note' => str_repeat('c', 301)])
        ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

    expect(($this->codes)($response))->toBe([
        ['APPOINTMENT_KIND_INVALID', 'kind'],
        ['DATE_INVALID', 'date'],
        ['TIME_INVALID', 'start'],
        ['TEXT_TOO_LONG', 'note'],
    ]);
});

test('CA-AGE-001: with 09:00–10:00 booked, 09:30–10:00 conflicts and lists the booking; 10:00–10:30 is free (RN-AGE-004, RN-AGE-010)', function (): void {
    ($this->as)($this->maria);
    $first = ($this->book)($this->maria, AppointmentInput::treatment($this->mariana))->assertCreated()->json('data.id');
    $joana = AppointmentInput::patient($this->clinic, 'Joana Ribeiro');

    ($this->book)($this->maria, AppointmentInput::treatment($joana, ['start' => '09:30', 'end' => '10:00']))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'APPOINTMENT_CONFLICT')
        ->assertJsonPath('reasons', [[
            'code' => 'APPOINTMENT_CONFLICT',
            'message' => 'Já existe um agendamento neste horário.',
            'appointment_id' => $first,
            'professional_id' => $this->maria->value,
            'date' => '2027-01-04',
            'start' => '09:00',
            'end' => '10:00',
        ]]);
    ($this->book)($this->maria, AppointmentInput::treatment($joana, ['start' => '10:00', 'end' => '10:30']))->assertCreated();
    ($this->book)($this->maria, AppointmentInput::commitment(['start' => '08:30', 'end' => '09:00']))->assertCreated();

    expect(($this->count)())->toBe(3);
});

test('RN-AGE-010: every overlapping booking is listed; another professional is free at the same time', function (): void {
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    ($this->as)($this->maria);
    ($this->book)($this->maria, AppointmentInput::commitment(['start' => '09:00', 'end' => '09:30']))->assertCreated();
    ($this->book)($this->maria, AppointmentInput::commitment(['start' => '10:00', 'end' => '10:30']))->assertCreated();

    $response = ($this->book)($this->maria, AppointmentInput::commitment(['start' => '08:30', 'end' => '11:00']))->assertUnprocessable();
    expect(array_column($response->json('reasons'), 'start'))->toBe(['09:00', '10:00']);

    ($this->book)($rafael, AppointmentInput::commitment(['start' => '08:30', 'end' => '11:00']))->assertCreated()->assertJsonPath('data.professional_id', $rafael->value);
});

test('CA-AGE-004: a cancelled or missed appointment frees its time (RN-AGE-032)', function (): void {
    ($this->as)($this->maria);
    ($this->book)($this->maria, AppointmentInput::treatment($this->mariana))->assertCreated();
    InTenant::run($this->clinic, static fn () => DB::table('scheduling.appointments')->update(['status' => 'cancelled']));

    ($this->book)($this->maria, AppointmentInput::treatment($this->mariana))->assertCreated();
    InTenant::run($this->clinic, static fn () => DB::table('scheduling.appointments')->where('status', 'scheduled')->update(['status' => 'missed']));

    ($this->book)($this->maria, AppointmentInput::commitment())->assertCreated();
    expect(($this->count)())->toBe(3);
});

test('CA-AGE-009: with Saturday 08:00–12:00 in the grid, 09:00 is booked and 13:00 is outside the working hours (RN-AGE-006)', function (): void {
    ($this->as)($this->maria);
    $this->putJson("/api/v1/agendas/{$this->maria->value}/working-hours", GridInput::of())->assertOk();

    ($this->book)($this->maria, AppointmentInput::commitment(['date' => '2027-01-09', 'start' => '09:00', 'end' => '09:30']))->assertCreated();
    ($this->book)($this->maria, AppointmentInput::commitment(['date' => '2027-01-09', 'start' => '13:00', 'end' => '13:30']))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'OUTSIDE_WORKING_HOURS')
        ->assertJsonPath('reasons.0.date', '2027-01-09');
    ($this->book)($this->maria, AppointmentInput::commitment(['date' => '2027-01-09', 'start' => '11:30', 'end' => '12:30']))->assertJsonPath('code', 'OUTSIDE_WORKING_HOURS');
    ($this->book)($this->maria, AppointmentInput::commitment(['date' => '2027-01-05']))->assertJsonPath('code', 'OUTSIDE_WORKING_HOURS');
    ($this->book)($this->maria, AppointmentInput::commitment(['date' => '2027-01-10']))->assertJsonPath('code', 'OUTSIDE_WORKING_HOURS');
});

test('CA-AGE-002: with Wednesday 12:00 blocked from a day on, booking 12:00 is refused; a Wednesday before it is free (RN-AGE-020, RN-AGE-021)', function (): void {
    ($this->as)($this->maria);
    $this->putJson("/api/v1/agendas/{$this->maria->value}/working-hours", [
        'effective_from' => '2027-01-11',
        ...GridInput::of([
            'days' => [['weekday' => 3, 'start' => '08:00', 'end' => '19:00']],
            'weekly_blocks' => [['weekday' => 3, 'start' => '12:00'], ['weekday' => 3, 'start' => '12:30']],
        ]),
    ])->assertOk();

    ($this->book)($this->maria, AppointmentInput::commitment(['date' => '2027-01-06', 'start' => '12:00', 'end' => '12:30']))->assertCreated();
    ($this->book)($this->maria, AppointmentInput::commitment(['date' => '2027-01-13', 'start' => '11:30', 'end' => '13:00']))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'SLOT_BLOCKED')
        ->assertJsonPath('reasons', [
            ['code' => 'SLOT_BLOCKED', 'message' => 'Este horário está bloqueado na agenda.', 'date' => '2027-01-13', 'start' => '12:00', 'end' => '12:30'],
            ['code' => 'SLOT_BLOCKED', 'message' => 'Este horário está bloqueado na agenda.', 'date' => '2027-01-13', 'start' => '12:30', 'end' => '13:00'],
        ]);
    ($this->book)($this->maria, AppointmentInput::commitment(['date' => '2027-01-13', 'start' => '13:00', 'end' => '13:30']))->assertCreated();
});

test('RN-AGE-014: booking in the past asks for confirmation and books nothing without it', function (): void {
    ($this->as)($this->maria);
    $past = AppointmentInput::treatment($this->mariana, ['date' => '2026-12-18']);

    ($this->book)($this->maria, $past)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'CONFIRMATION_REQUIRED')
        ->assertJsonPath('reasons', [[
            'code' => 'APPOINTMENT_IN_PAST',
            'message' => 'Este horário já passou. Confirme para registrar mesmo assim.',
            'date' => '2026-12-18',
            'start' => '09:00',
            'end' => '10:00',
        ]]);
    expect(($this->count)())->toBe(0);

    ($this->book)($this->maria, [...$past, 'confirmations' => ['APPOINTMENT_IN_PAST']])->assertCreated();
    $audit = InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', 'scheduling.appointment_scheduled')->sole());
    expect(json_decode($audit->metadata, true)['confirmations'])->toBe('APPOINTMENT_IN_PAST');
});

test('RN-AGE-014: a time that started a minute ago is past; one starting now is not', function (): void {
    $this->clock->setTo('2027-01-04 09:01:00');
    ($this->as)($this->maria);
    ($this->book)($this->maria, AppointmentInput::commitment())->assertJsonPath('code', 'CONFIRMATION_REQUIRED');

    $this->clock->setTo('2027-01-04 09:00:00');
    ($this->book)($this->maria, AppointmentInput::commitment())->assertCreated();
});

test('RN-AGE-014: a refusal comes before the warning: a past time outside the hours is refused, not confirmed', function (): void {
    ($this->as)($this->maria);

    ($this->book)($this->maria, AppointmentInput::commitment(['date' => '2026-12-19', 'confirmations' => ['APPOINTMENT_IN_PAST']]))
        ->assertUnprocessable()->assertJsonPath('code', 'OUTSIDE_WORKING_HOURS');
});

test('CA-AGE-012: Mariana booked at 09:00 with Dra. Maria Teles asks for confirmation at 09:00 with Dr. Rafael Couto (RN-AGE-016)', function (): void {
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    ($this->as)($this->maria);
    $withMaria = ($this->book)($this->maria, AppointmentInput::treatment($this->mariana))->assertCreated()->json('data.id');
    ($this->book)($this->maria, AppointmentInput::commitment(['start' => '11:00', 'end' => '11:30']))->assertCreated();

    ($this->book)($rafael, AppointmentInput::treatment($this->mariana, ['start' => '09:30', 'end' => '10:30']))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'CONFIRMATION_REQUIRED')
        ->assertJsonPath('reasons', [[
            'code' => 'PATIENT_DOUBLE_BOOKED',
            'message' => 'O paciente já tem atendimento neste horário em outra agenda.',
            'appointment_id' => $withMaria,
            'professional_id' => $this->maria->value,
            'date' => '2027-01-04',
            'start' => '09:00',
            'end' => '10:00',
        ]]);

    ($this->book)($rafael, AppointmentInput::treatment($this->mariana, ['start' => '09:30', 'end' => '10:30', 'confirmations' => ['PATIENT_DOUBLE_BOOKED']]))->assertCreated();
    ($this->book)($rafael, AppointmentInput::treatment($this->mariana, ['start' => '10:30', 'end' => '11:00']))->assertCreated();
});

test('RN-AGE-016: in the past and double booked, both warnings come at once and each needs its own confirmation', function (): void {
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    ($this->as)($this->maria);
    ($this->book)($this->maria, AppointmentInput::treatment($this->mariana, ['date' => '2026-12-18', 'confirmations' => ['APPOINTMENT_IN_PAST']]))->assertCreated();
    $past = AppointmentInput::treatment($this->mariana, ['date' => '2026-12-18']);

    expect(array_column(($this->book)($rafael, $past)->assertUnprocessable()->json('reasons'), 'code'))->toBe(['APPOINTMENT_IN_PAST', 'PATIENT_DOUBLE_BOOKED'])
        ->and(array_column(($this->book)($rafael, [...$past, 'confirmations' => ['APPOINTMENT_IN_PAST']])->json('reasons'), 'code'))->toBe(['PATIENT_DOUBLE_BOOKED']);
    ($this->book)($rafael, [...$past, 'confirmations' => ['PATIENT_DOUBLE_BOOKED', 'APPOINTMENT_IN_PAST']])->assertCreated();
    ($this->book)($rafael, AppointmentInput::commitment(['confirmations' => ['ANYTHING']]))->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
});

test('RN-AGE-016: a cancelled treatment on another agenda is no double booking', function (): void {
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    ($this->as)($this->maria);
    ($this->book)($this->maria, AppointmentInput::treatment($this->mariana))->assertCreated();
    InTenant::run($this->clinic, static fn () => DB::table('scheduling.appointments')->update(['status' => 'cancelled']));

    ($this->book)($rafael, AppointmentInput::treatment($this->mariana))->assertCreated();
});

test('RN-AGE-048: any member sees an appointment; booking requires schedule.manage, even on the own agenda', function (): void {
    $juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    ($this->as)($this->maria);
    $id = ($this->book)($this->maria, AppointmentInput::commitment())->assertCreated()->json('data.id');
    foreach ([$juliana, $rafael] as $user) {
        $granted = array_values(array_diff($this->getJson('/api/v1/me/permissions')->json('data'), ['schedule.manage', 'schedule.configure']));
        $this->putJson("/api/v1/users/{$user->value}/permissions", ['permissions' => $granted])->assertNoContent();
    }

    ($this->as)($juliana);
    $this->getJson("/api/v1/appointments/{$id}")->assertOk()->assertJsonPath('data.id', $id);
    ($this->book)($this->maria, AppointmentInput::commitment(['start' => '10:00', 'end' => '10:30']))
        ->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'schedule.manage');

    ($this->as)($rafael);
    ($this->book)($rafael, AppointmentInput::commitment())->assertForbidden();
});

test('RN-AGE-047: a removed professional or a collaborator has no agenda to book on (404)', function (): void {
    $juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    ($this->as)($this->maria);
    $this->deleteJson("/api/v1/users/{$rafael->value}")->assertNoContent();

    foreach ([$juliana, $rafael] as $user) {
        ($this->book)($user, AppointmentInput::commitment())->assertNotFound()->assertJsonPath('code', 'PROFESSIONAL_NOT_FOUND');
    }
});

test('ADR-0004: an unknown appointment, or one of another clinic, is not found (404)', function (): void {
    $other = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'titular.outra@clinica.example');
    $theirs = AppointmentInput::storedCommitment($other['clinic'], $other['user'], $other['user']);
    ($this->as)($this->maria);

    $this->getJson("/api/v1/appointments/{$theirs->value}")->assertNotFound()->assertJsonPath('code', 'APPOINTMENT_NOT_FOUND');
    $this->getJson('/api/v1/appointments/0193b4c2-0000-7000-8000-00000000dead')->assertNotFound();
    ($this->book)($other['user'], AppointmentInput::commitment())->assertNotFound();
});

test('ADR-0002: only the shape is checked at the edge; a missing day or times is a 422', function (): void {
    ($this->as)($this->maria);

    ($this->book)($this->maria, ['kind' => 'commitment', 'description' => 'Reunião'])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
    ($this->book)($this->maria, AppointmentInput::commitment(['confirmations' => 'APPOINTMENT_IN_PAST']))->assertUnprocessable();
});
