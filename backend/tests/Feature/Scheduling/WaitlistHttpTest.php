<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresClinicPatients;
use OdontoApp\Scheduling\Application\Agenda\AgendaDays;
use OdontoApp\Scheduling\Application\Appointments\ScheduleAppointment;
use OdontoApp\Scheduling\Application\Waitlist\AddWaitlistRequest;
use OdontoApp\Scheduling\Application\Waitlist\CloseWaitlistRequest;
use OdontoApp\Scheduling\Application\Waitlist\EditWaitlistRequest;
use OdontoApp\Scheduling\Application\Waitlist\ListWaitlist;
use OdontoApp\Scheduling\Application\Waitlist\MatchWaitlist;
use OdontoApp\Scheduling\Application\Waitlist\WaitlistBoard;
use OdontoApp\Scheduling\Application\Waitlist\WaitlistForm;
use OdontoApp\Scheduling\Application\Waitlist\WaitlistRequestView;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAppointmentRepository;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresWaitlistRequestRepository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The waiting list for fit-ins (RN-AGE-050 to 053, D-053, D-066). Today is
 * Sunday, 2026-12-20, 09:00 in São Paulo; 2027-01-07 is a Thursday.
 */

mutates(
    AddWaitlistRequest::class,
    EditWaitlistRequest::class,
    CloseWaitlistRequest::class,
    ListWaitlist::class,
    MatchWaitlist::class,
    WaitlistBoard::class,
    WaitlistForm::class,
    WaitlistRequestView::class,
    PostgresWaitlistRequestRepository::class,
    PostgresAppointmentRepository::class,
    PostgresClinicPatients::class,
    ScheduleAppointment::class,
    AgendaDays::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-20 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->actingAs(CrossTenantProbe::sessionUser($this->maria));
    $this->mariana = AppointmentInput::patient($this->clinic);
    $this->joana = new Uuid($this->postJson('/api/v1/patients', ['name' => 'Joana Ribeiro', 'mobile' => '11973210098'])->assertCreated()->json('data.patient_id'));
    $this->carlos = AppointmentInput::patient($this->clinic, 'Carlos Eduardo Nunes');
    $this->add = function (array $body): TestResponse {
        $response = $this->postJson('/api/v1/waitlist', $body);
        $this->clock->advance('PT1M');

        return $response;
    };
    $this->list = fn (string $query = ''): TestResponse => $this->getJson('/api/v1/waitlist'.$query)->assertOk();
    $this->book = fn (Uuid $professional, array $body): TestResponse => $this->postJson("/api/v1/agendas/{$professional->value}/appointments", $body);
    $this->released = fn (Uuid $professional, string $date): array => $this->getJson("/api/v1/agendas/{$professional->value}/days?from={$date}&to={$date}")->assertOk()->json('data.days.0.released');
    $this->matches = fn (Uuid $professional, string $date, string $start, string $end): array => array_column(
        $this->getJson("/api/v1/agendas/{$professional->value}/waitlist-matches?date={$date}&start={$start}&end={$end}")->assertOk()->json('data'),
        'patient_name',
    );
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->cancel = fn (string $id) => $this->putJson("/api/v1/appointments/{$id}/status", ['version' => 1, 'status' => 'cancelled'])->assertOk();
});

test('RN-AGE-050: a request has the patient, a professional or any, weekdays and shift, a last day and a note; the list shows whom to call', function (): void {
    $response = ($this->add)([
        'patient_id' => $this->joana->value,
        'professional_id' => $this->rafael->value,
        'weekdays' => [5, 3],
        'shift' => 'afternoon',
        'until' => '2027-01-31',
        'note' => '  Quer adiantar   a consulta.  ',
    ])->assertCreated();

    expect($response->json('data'))->toMatchArray([
        'patient_id' => $this->joana->value,
        'patient_name' => 'Joana Ribeiro',
        'patient_phone' => '11973210098',
        'professional_id' => $this->rafael->value,
        'weekdays' => [3, 5],
        'shift' => 'afternoon',
        'until' => '2027-01-31',
        'note' => 'Quer adiantar a consulta.',
        'status' => 'open',
        'appointment_id' => null,
        'created_at' => '2026-12-20T09:00:00-03:00',
        'closed_at' => null,
        'version' => 1,
    ]);

    ($this->add)(['patient_id' => $this->carlos->value])->assertCreated()
        ->assertJsonPath('data.professional_id', null)
        ->assertJsonPath('data.weekdays', [])
        ->assertJsonPath('data.shift', 'any')
        ->assertJsonPath('data.patient_phone', null);

    expect(array_column(($this->list)()->json('data'), 'patient_name'))->toBe(['Joana Ribeiro', 'Carlos Eduardo Nunes']);

    $audit = InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', 'scheduling.waitlist_request_added')->count());
    expect($audit)->toBe(2);
});

test('RN-AGE-050: every broken field comes back at once', function (): void {
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);

    expect(($this->codes)(($this->add)([
        'professional_id' => $joana->value,
        'weekdays' => [1, 8, 'mon'],
        'shift' => 'night',
        'until' => '2026-12-19',
        'note' => str_repeat('a', 301),
    ])->assertUnprocessable()))->toBe([
        ['PATIENT_REQUIRED', 'patient_id'],
        ['PROFESSIONAL_NOT_FOUND', 'professional_id'],
        ['WEEKDAY_INVALID', 'weekdays.1'],
        ['WEEKDAY_INVALID', 'weekdays.2'],
        ['WAITLIST_SHIFT_INVALID', 'shift'],
        ['WAITLIST_UNTIL_IN_PAST', 'until'],
        ['TEXT_TOO_LONG', 'note'],
    ])->and(($this->codes)(($this->add)(['patient_id' => 'abc', 'until' => '31/01/2027'])->assertUnprocessable()))->toBe([
        ['UUID_INVALID', 'patient_id'],
        ['DATE_INVALID', 'until'],
    ]);

    $this->deleteJson("/api/v1/patients/{$this->carlos->value}")->assertNoContent();
    expect(($this->codes)(($this->add)(['patient_id' => $this->carlos->value])->assertUnprocessable()))->toBe([['PATIENT_NOT_FOUND', 'patient_id']]);
});

test('RN-AGE-050: a request on the list is edited at the version seen; the patient stays', function (): void {
    $id = ($this->add)(['patient_id' => $this->joana->value, 'shift' => 'morning'])->json('data.id');

    $this->putJson("/api/v1/waitlist/{$id}", ['version' => 1, 'professional_id' => $this->maria->value, 'weekdays' => [2], 'shift' => 'afternoon', 'note' => 'Só terça'])->assertOk()
        ->assertJsonPath('data.professional_id', $this->maria->value)
        ->assertJsonPath('data.weekdays', [2])
        ->assertJsonPath('data.shift', 'afternoon')
        ->assertJsonPath('data.note', 'Só terça')
        ->assertJsonPath('data.version', 2);

    $this->putJson("/api/v1/waitlist/{$id}", ['version' => 1, 'shift' => 'any'])->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
    $this->putJson("/api/v1/waitlist/{$id}", ['version' => 2, 'patient_id' => $this->carlos->value])->assertUnprocessable();
    $this->putJson("/api/v1/waitlist/{$id}", ['version' => 2, 'shift' => 'night'])->assertUnprocessable()->assertJsonPath('violations.0.code', 'WAITLIST_SHIFT_INVALID');
    $this->putJson('/api/v1/waitlist/0193b4c2-0000-7000-8000-00000000dead', ['version' => 1])->assertNotFound()->assertJsonPath('code', 'WAITLIST_REQUEST_NOT_FOUND');

    $this->postJson("/api/v1/waitlist/{$id}/close", ['version' => 2])->assertOk()->assertJsonPath('data.status', 'closed')->assertJsonPath('data.closed_at', '2026-12-20T09:01:00-03:00');
    $this->putJson("/api/v1/waitlist/{$id}", ['version' => 3, 'shift' => 'any'])->assertUnprocessable()->assertJsonPath('code', 'WAITLIST_REQUEST_CLOSED');
    $this->postJson("/api/v1/waitlist/{$id}/close", ['version' => 3])->assertUnprocessable()->assertJsonPath('code', 'WAITLIST_REQUEST_CLOSED');
    expect(($this->list)()->json('data'))->toBe([]);
});

test('CA-AGE-014: a cancelled Thursday at 09:00 shows the requests for any professional in the morning; booking from the list fits the request; one past its last day is gone', function (): void {
    $joanaRequest = ($this->add)(['patient_id' => $this->joana->value, 'shift' => 'morning'])->json('data.id');
    ($this->add)(['patient_id' => $this->carlos->value, 'shift' => 'morning', 'until' => '2026-12-31']);
    ($this->add)(['patient_id' => $this->mariana->value, 'professional_id' => $this->rafael->value]);
    ($this->add)(['patient_id' => $this->mariana->value, 'shift' => 'afternoon']);

    $lucas = AppointmentInput::patient($this->clinic, 'Lucas Ferreira');
    $cancelled = ($this->book)($this->maria, AppointmentInput::treatment($lucas, ['date' => '2027-01-07']))->assertCreated()->json('data.id');
    expect(($this->released)($this->maria, '2027-01-07'))->toBe([]);

    ($this->cancel)($cancelled);

    expect(($this->released)($this->maria, '2027-01-07'))->toBe([['start' => '09:00', 'end' => '10:00', 'waitlist' => 2]])
        ->and(($this->matches)($this->maria, '2027-01-07', '09:00', '10:00'))->toBe(['Joana Ribeiro', 'Carlos Eduardo Nunes']);

    $this->clock->setTo('2027-01-01 09:00:00');

    expect(($this->released)($this->maria, '2027-01-07'))->toBe([['start' => '09:00', 'end' => '10:00', 'waitlist' => 1]])
        ->and(($this->matches)($this->maria, '2027-01-07', '09:00', '10:00'))->toBe(['Joana Ribeiro']);

    $appointment = ($this->book)($this->maria, AppointmentInput::treatment($this->joana, ['date' => '2027-01-07', 'waitlist_request_id' => $joanaRequest]))->assertCreated()->json('data.id');

    expect(($this->released)($this->maria, '2027-01-07'))->toBe([])
        ->and(array_column(($this->list)()->json('data'), 'patient_name'))->toBe(['Mariana Lopes', 'Mariana Lopes'])
        ->and(($this->list)("?patient_id={$this->joana->value}")->json('data.0'))->toMatchArray(['status' => 'fitted', 'appointment_id' => $appointment, 'closed_at' => '2027-01-01T09:00:00-03:00', 'version' => 2]);

    $audit = InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', 'scheduling.waitlist_request_fitted')->value('metadata'));
    expect(json_decode((string) $audit, true))->toBe(['appointment_id' => $appointment]);
});

test('RN-AGE-051: rescheduling frees the old time; a time taken again, blocked or already gone shows no release', function (): void {
    ($this->add)(['patient_id' => $this->joana->value, 'weekdays' => [1], 'shift' => 'afternoon']);
    $moved = ($this->book)($this->maria, AppointmentInput::treatment($this->mariana, ['start' => '14:00', 'end' => '15:00']))->assertCreated()->json('data.id');

    $this->putJson("/api/v1/appointments/{$moved}/time", ['version' => 1, 'date' => '2027-01-04', 'start' => '16:00', 'end' => '17:00'])->assertOk();

    expect(($this->released)($this->maria, '2027-01-04'))->toBe([['start' => '14:00', 'end' => '15:00', 'waitlist' => 1]])
        ->and(($this->released)($this->rafael, '2027-01-04'))->toBe([]);

    $this->postJson("/api/v1/agendas/{$this->maria->value}/blocks", ['from' => '2027-01-04', 'start' => '14:30', 'end' => '15:00'])->assertCreated();
    expect(($this->released)($this->maria, '2027-01-04'))->toBe([]);

    $other = ($this->book)($this->maria, AppointmentInput::treatment($this->carlos, ['date' => '2027-01-11', 'start' => '10:00', 'end' => '11:00']))->assertCreated()->json('data.id');
    ($this->cancel)($other);
    ($this->book)($this->maria, AppointmentInput::commitment(['date' => '2027-01-11', 'start' => '10:30', 'end' => '11:00']))->assertCreated();
    expect(($this->released)($this->maria, '2027-01-11'))->toBe([]);

    $this->clock->setTo('2027-01-11 10:30:00');
    $late = ($this->book)($this->maria, AppointmentInput::treatment($this->carlos, ['date' => '2027-01-11', 'start' => '15:00', 'end' => '16:00']))->assertCreated()->json('data.id');
    ($this->cancel)($late);
    expect(($this->released)($this->maria, '2027-01-11'))->toBe([['start' => '15:00', 'end' => '16:00', 'waitlist' => 1]]);

    $this->clock->setTo('2027-01-11 15:30:00');
    expect(($this->released)($this->maria, '2027-01-11'))->toBe([]);
});

test('RN-AGE-052: booking from the list checks the request, and a refused booking leaves it on the list; closed requests stay in the history', function (): void {
    $joanaRequest = ($this->add)(['patient_id' => $this->joana->value])->json('data.id');
    $closed = ($this->add)(['patient_id' => $this->joana->value, 'until' => '2026-12-21'])->json('data.id');
    $this->postJson("/api/v1/waitlist/{$closed}/close", ['version' => 1])->assertOk();
    $expired = ($this->add)(['patient_id' => $this->joana->value, 'until' => '2026-12-21'])->json('data.id');

    expect(($this->codes)(($this->book)($this->maria, AppointmentInput::treatment($this->mariana, ['waitlist_request_id' => $joanaRequest]))->assertUnprocessable()))->toBe([['WAITLIST_PATIENT_MISMATCH', 'waitlist_request_id']])
        ->and(($this->codes)(($this->book)($this->maria, AppointmentInput::treatment($this->joana, ['waitlist_request_id' => $closed, 'start' => '07:00']))->assertUnprocessable()))->toContain(['WAITLIST_REQUEST_CLOSED', 'waitlist_request_id'])
        ->and(($this->codes)(($this->book)($this->maria, AppointmentInput::treatment($this->joana, ['waitlist_request_id' => '0193b4c2-0000-7000-8000-00000000dead']))->assertUnprocessable()))->toBe([['WAITLIST_REQUEST_NOT_FOUND', 'waitlist_request_id']])
        ->and(($this->codes)(($this->book)($this->maria, AppointmentInput::treatment($this->joana, ['waitlist_request_id' => 'xyz']))->assertUnprocessable()))->toBe([['UUID_INVALID', 'waitlist_request_id']]);
    ($this->book)($this->maria, AppointmentInput::commitment(['waitlist_request_id' => $joanaRequest]))->assertUnprocessable();
    $this->postJson("/api/v1/agendas/{$this->maria->value}/appointment-series", [...AppointmentInput::treatment($this->joana), 'waitlist_request_id' => $joanaRequest, 'repeat' => ['every' => 'week', 'times' => 2]])->assertUnprocessable();

    ($this->book)($this->maria, AppointmentInput::commitment(['start' => '09:00', 'end' => '09:30']))->assertCreated();
    ($this->book)($this->maria, AppointmentInput::treatment($this->joana, ['waitlist_request_id' => $joanaRequest]))->assertUnprocessable()->assertJsonPath('code', 'APPOINTMENT_CONFLICT');

    $this->clock->setTo('2026-12-22 09:00:00');

    expect(($this->list)()->json('data.0'))->toMatchArray(['id' => $joanaRequest, 'status' => 'open', 'version' => 1])
        ->and(array_map(static fn (array $r): array => [$r['id'], $r['status']], ($this->list)("?patient_id={$this->joana->value}")->json('data')))->toBe([
            [$expired, 'expired'],
            [$closed, 'closed'],
            [$joanaRequest, 'open'],
        ]);

    $this->getJson('/api/v1/waitlist?patient_id=abc')->assertUnprocessable()->assertJsonPath('violations.0.field', 'patient_id');
});

test('RN-AGE-053: a removed patient leaves the waiting list; their history stays, without name', function (): void {
    $id = ($this->add)(['patient_id' => $this->carlos->value])->json('data.id');
    $lucas = AppointmentInput::patient($this->clinic, 'Lucas Ferreira');
    $cancelled = ($this->book)($this->maria, AppointmentInput::treatment($lucas))->assertCreated()->json('data.id');
    ($this->cancel)($cancelled);
    expect(($this->released)($this->maria, AppointmentInput::MONDAY))->toBe([['start' => '09:00', 'end' => '10:00', 'waitlist' => 1]]);

    $this->deleteJson("/api/v1/patients/{$this->carlos->value}")->assertNoContent();

    expect(($this->list)()->json('data'))->toBe([])
        ->and(($this->released)($this->maria, AppointmentInput::MONDAY))->toBe([['start' => '09:00', 'end' => '10:00', 'waitlist' => 0]])
        ->and(($this->matches)($this->maria, AppointmentInput::MONDAY, '09:00', '10:00'))->toBe([])
        ->and(($this->list)("?patient_id={$this->carlos->value}")->json('data.0'))->toMatchArray(['id' => $id, 'patient_name' => null, 'status' => 'open']);
});

test('RN-AGE-048: every member sees the waiting list and the matches; changing it asks for schedule.manage', function (): void {
    $id = ($this->add)(['patient_id' => $this->joana->value])->json('data.id');
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->putJson("/api/v1/users/{$joana->value}/permissions", ['permissions' => []])->assertNoContent();
    $this->actingAs(CrossTenantProbe::sessionUser($joana));

    expect(($this->list)()->json('data'))->toHaveCount(1)
        ->and(($this->matches)($this->maria, AppointmentInput::MONDAY, '09:00', '10:00'))->toBe(['Joana Ribeiro']);
    $this->getJson("/api/v1/agendas/{$this->maria->value}/waitlist-matches?date=2027-01-04&start=10:00&end=09:00")->assertUnprocessable();
    $this->getJson("/api/v1/agendas/{$joana->value}/waitlist-matches?date=2027-01-04&start=09:00&end=10:00")->assertNotFound();

    ($this->add)(['patient_id' => $this->carlos->value])->assertForbidden();
    $this->putJson("/api/v1/waitlist/{$id}", ['version' => 1, 'shift' => 'morning'])->assertForbidden();
    $this->postJson("/api/v1/waitlist/{$id}/close", ['version' => 1])->assertForbidden();
});
