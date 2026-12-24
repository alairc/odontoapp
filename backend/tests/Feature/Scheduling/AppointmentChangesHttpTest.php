<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Scheduling\Application\Appointments\AppointmentEvents;
use OdontoApp\Scheduling\Application\Appointments\ChangeAppointmentNote;
use OdontoApp\Scheduling\Application\Appointments\ChangeAppointmentStatus;
use OdontoApp\Scheduling\Application\Appointments\GetAppointment;
use OdontoApp\Scheduling\Application\Appointments\MarkAppointmentReminder;
use OdontoApp\Scheduling\Application\Appointments\RescheduleAppointment;
use OdontoApp\Scheduling\Contracts\Events\V1\AppointmentEvent;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AppointmentNoteController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AppointmentReminderController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AppointmentStatusController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\RescheduleAppointmentController;
use OdontoApp\Scheduling\Interfaces\Http\Requests\AppointmentChangeRequest;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Changing an appointment over HTTP: reschedule (RN-AGE-013), status
 * (RN-AGE-030 to 036), reminder (RN-AGE-031) and note (RN-AGE-015). Today is
 * Sunday, 2026-12-20, 09:00 in São Paulo; Monday 2027-01-04 is inside the
 * default grid.
 */

mutates(
    RescheduleAppointment::class,
    ChangeAppointmentStatus::class,
    MarkAppointmentReminder::class,
    ChangeAppointmentNote::class,
    GetAppointment::class,
    AppointmentEvents::class,
    AppointmentEvent::class,
    RescheduleAppointmentController::class,
    AppointmentStatusController::class,
    AppointmentReminderController::class,
    AppointmentNoteController::class,
    AppointmentChangeRequest::class,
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

    $this->book = fn (array $body, ?Uuid $professional = null): string => $this->postJson('/api/v1/agendas/'.($professional ?? $this->maria)->value.'/appointments', $body)->assertCreated()->json('data.id');
    $this->version = fn (string $id): int => $this->getJson("/api/v1/appointments/{$id}")->json('data.version');
    $this->move = fn (string $id, array $body): TestResponse => $this->putJson("/api/v1/appointments/{$id}/time", ['version' => ($this->version)($id), ...$body]);
    $this->status = fn (string $id, string $status, ?string $reason = null): TestResponse => $this->putJson("/api/v1/appointments/{$id}/status", ['version' => ($this->version)($id), 'status' => $status, 'reason' => $reason]);
    $this->events = fn (): array => InTenant::run($this->clinic, static fn (): array => DB::table('shared.outbox_messages')->where('event_name', 'like', 'scheduling.%')->orderBy('recorded_at')->pluck('event_name')->all());
});

test('RN-AGE-013: rescheduling moves the appointment, frees the old time and publishes the event', function (): void {
    $id = ($this->book)(AppointmentInput::treatment($this->mariana));

    ($this->move)($id, ['date' => '2027-01-05', 'start' => '14:00', 'end' => '15:00'])->assertOk()
        ->assertJsonPath('data.date', '2027-01-05')->assertJsonPath('data.start', '14:00')->assertJsonPath('data.end', '15:00')
        ->assertJsonPath('data.status', 'scheduled')->assertJsonPath('data.version', 2);
    ($this->book)(AppointmentInput::commitment());

    $outbox = InTenant::run($this->clinic, static fn () => DB::table('shared.outbox_messages')->where('event_name', 'scheduling.appointment_rescheduled.v1')->sole());
    expect(json_decode($outbox->payload, true))->toEqual([
        'appointment_id' => $id,
        'clinic_id' => $this->clinic->value,
        'professional_id' => $this->maria->value,
        'patient_id' => $this->mariana->value,
        'kind' => 'treatment',
        'starts_at' => '2027-01-05T17:00:00+00:00',
        'ends_at' => '2027-01-05T18:00:00+00:00',
        'changed_by' => $this->maria->value,
    ]);
    $audit = InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', 'scheduling.appointment_rescheduled')->sole());
    expect(json_decode($audit->metadata, true))->toBe(['to' => '2027-01-05 14:00-15:00', 'from' => '2027-01-04 09:00-10:00', 'confirmations' => '']);
});

test('RN-AGE-013: rescheduling goes through the same checks; the appointment does not conflict with itself', function (): void {
    $id = ($this->book)(AppointmentInput::treatment($this->mariana));
    ($this->book)(AppointmentInput::commitment(['start' => '11:00', 'end' => '11:30']));

    ($this->move)($id, ['date' => '2027-01-04', 'start' => '09:30', 'end' => '10:30'])->assertOk();
    ($this->move)($id, ['date' => '2027-01-04', 'start' => '10:30', 'end' => '11:30'])->assertUnprocessable()->assertJsonPath('code', 'APPOINTMENT_CONFLICT');
    ($this->move)($id, ['date' => '2027-01-04', 'start' => '18:30', 'end' => '19:30'])->assertJsonPath('code', 'OUTSIDE_WORKING_HOURS');
    ($this->move)($id, ['date' => '2027-01-04', 'start' => '09:10', 'end' => '10:00'])->assertJsonPath('violations.0.code', 'TIME_OFF_SLOT');
    ($this->move)($id, ['date' => '2026-12-18', 'start' => '09:00', 'end' => '10:00'])->assertJsonPath('code', 'CONFIRMATION_REQUIRED');
    ($this->move)($id, ['date' => '2026-12-18', 'start' => '09:00', 'end' => '10:00', 'confirmations' => ['APPOINTMENT_IN_PAST']])->assertOk();

    expect($this->getJson("/api/v1/appointments/{$id}")->json('data.date'))->toBe('2026-12-18');
});

test('RN-AGE-013: a cancelled or missed appointment is not rescheduled', function (): void {
    $id = ($this->book)(AppointmentInput::treatment($this->mariana));
    ($this->status)($id, 'cancelled')->assertOk();

    ($this->move)($id, ['date' => '2027-01-05', 'start' => '09:00', 'end' => '10:00'])->assertUnprocessable()->assertJsonPath('code', 'APPOINTMENT_NOT_RESCHEDULABLE');
});

test('RN-AGE-013: a change over an older version is refused (409)', function (): void {
    $id = ($this->book)(AppointmentInput::treatment($this->mariana));
    ($this->status)($id, 'confirmed')->assertOk();

    $this->putJson("/api/v1/appointments/{$id}/time", ['version' => 1, 'date' => '2027-01-05', 'start' => '09:00', 'end' => '10:00'])->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
    $this->putJson("/api/v1/appointments/{$id}/status", ['version' => 1, 'status' => 'cancelled'])->assertConflict();
    $this->putJson("/api/v1/appointments/{$id}/reminder", ['version' => 1, 'done' => true])->assertConflict();
    $this->putJson("/api/v1/appointments/{$id}/note", ['version' => 1, 'note' => 'x'])->assertConflict();
});

test('RN-AGE-032: cancelling an appointment frees its time for another booking (CA-AGE-004)', function (): void {
    $id = ($this->book)(AppointmentInput::treatment($this->mariana));
    ($this->status)($id, 'cancelled')->assertOk()->assertJsonPath('data.status', 'cancelled');

    ($this->book)(AppointmentInput::commitment());
});

test('RN-AGE-030: a cancelled or missed appointment comes back to scheduled only while its time is free', function (): void {
    $cancelled = ($this->book)(AppointmentInput::treatment($this->mariana));
    ($this->status)($cancelled, 'cancelled')->assertOk();
    ($this->status)($cancelled, 'scheduled')->assertOk()->assertJsonPath('data.status', 'scheduled');

    ($this->status)($cancelled, 'cancelled')->assertOk();
    $other = ($this->book)(AppointmentInput::commitment(['start' => '09:30', 'end' => '10:00']));
    ($this->status)($cancelled, 'scheduled')->assertUnprocessable()->assertJsonPath('code', 'APPOINTMENT_CONFLICT')->assertJsonPath('reasons.0.appointment_id', $other);
});

test('CA-AGE-006: Cancelled → Missed is refused with INVALID_STATUS_TRANSITION, and so is any jump outside the table', function (): void {
    $id = ($this->book)(AppointmentInput::treatment($this->mariana));
    ($this->status)($id, 'cancelled')->assertOk();

    ($this->status)($id, 'missed')->assertUnprocessable()->assertJsonPath('code', 'INVALID_STATUS_TRANSITION')
        ->assertJsonPath('reasons.0.from', 'cancelled')->assertJsonPath('reasons.0.to', 'missed');
    ($this->status)($id, 'confirmed')->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');
    ($this->status)($id, 'cancelled')->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');
    ($this->status)($id, 'done')->assertUnprocessable()->assertJsonPath('violations.0.code', 'STATUS_INVALID')->assertJsonPath('violations.0.field', 'status');
});

test('CA-AGE-007: Attended only from the start; back to Confirmed the same day with a reason; the next day it is final (RN-AGE-033, RN-AGE-036)', function (): void {
    $id = ($this->book)(AppointmentInput::treatment($this->mariana));
    ($this->status)($id, 'confirmed')->assertOk();

    $this->clock->setTo('2027-01-04 08:59:00');
    ($this->status)($id, 'attended')->assertUnprocessable()->assertJsonPath('code', 'APPOINTMENT_NOT_STARTED');
    ($this->status)($id, 'missed')->assertJsonPath('code', 'APPOINTMENT_NOT_STARTED');

    $this->clock->setTo('2027-01-04 09:00:00');
    ($this->status)($id, 'attended')->assertOk()->assertJsonPath('data.status', 'attended');

    $this->clock->setTo('2027-01-04 18:00:00');
    ($this->status)($id, 'confirmed')->assertUnprocessable()->assertJsonPath('violations.0.code', 'REVERSAL_REASON_REQUIRED')->assertJsonPath('violations.0.field', 'reason');
    ($this->status)($id, 'confirmed', 'Marcado no paciente errado')->assertOk()->assertJsonPath('data.status', 'confirmed');
    ($this->status)($id, 'attended')->assertOk();

    $this->clock->setTo('2027-01-05 08:00:00');
    ($this->status)($id, 'confirmed', 'Engano')->assertUnprocessable()->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');
});

test('RN-AGE-034: every status change keeps who, when and the reason, and publishes its event', function (): void {
    $id = ($this->book)(AppointmentInput::treatment($this->mariana));
    $step = function (string $status, ?string $reason = null) use ($id): TestResponse {
        $this->clock->advance('PT1M');

        return ($this->status)($id, $status, $reason)->assertOk();
    };
    $step('confirmed');
    $step('scheduled');
    $step('cancelled', 'Paciente pediu');
    $step('scheduled');
    $this->clock->setTo('2027-01-04 09:30:00');
    $step('missed');
    $step('scheduled');
    $step('attended');
    $response = $step('confirmed', 'Engano');

    expect(array_map(static fn (array $c): string => "{$c['from']}>{$c['to']}", $response->json('data.status_history')))->toBe([
        'scheduled>confirmed', 'confirmed>scheduled', 'scheduled>cancelled', 'cancelled>scheduled',
        'scheduled>missed', 'missed>scheduled', 'scheduled>attended', 'attended>confirmed',
    ])
        ->and($response->json('data.status_history.2'))->toBe([
            'from' => 'scheduled',
            'to' => 'cancelled',
            'changed_by' => $this->maria->value,
            'changed_at' => '2026-12-20T09:03:00-03:00',
            'reason' => 'Paciente pediu',
        ])
        ->and($response->json('data.status_history.7.changed_at'))->toBe('2027-01-04T09:34:00-03:00')
        ->and(($this->events)())->toBe([
            'scheduling.appointment_confirmed.v1',
            'scheduling.appointment_returned_to_scheduled.v1',
            'scheduling.appointment_cancelled.v1',
            'scheduling.appointment_returned_to_scheduled.v1',
            'scheduling.appointment_missed.v1',
            'scheduling.appointment_returned_to_scheduled.v1',
            'scheduling.appointment_attended.v1',
            'scheduling.appointment_attendance_reverted.v1',
        ]);

    $audit = InTenant::run($this->clinic, static fn (): int => DB::table('shared.audit_log')->where('action', 'scheduling.appointment_status_changed')->count());
    expect($audit)->toBe(8);
});

test('RN-AGE-031: the reminder is a mark with who and when, on scheduled or confirmed appointments, without changing the status', function (): void {
    $id = ($this->book)(AppointmentInput::treatment($this->mariana));
    $juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria);

    $this->actingAs(CrossTenantProbe::sessionUser($juliana));
    $this->putJson("/api/v1/appointments/{$id}/reminder", ['version' => 1, 'done' => true])->assertOk()
        ->assertJsonPath('data.reminder', ['done_at' => '2026-12-20T09:00:00-03:00', 'done_by' => $juliana->value])
        ->assertJsonPath('data.status', 'scheduled');

    $this->clock->advance('PT1H');
    $this->actingAs(CrossTenantProbe::sessionUser($this->maria));
    $this->putJson("/api/v1/appointments/{$id}/reminder", ['version' => 2, 'done' => true])->assertOk()->assertJsonPath('data.reminder.done_by', $juliana->value);
    $this->putJson("/api/v1/appointments/{$id}/reminder", ['version' => 3, 'done' => false])->assertOk()->assertJsonPath('data.reminder', null);

    ($this->status)($id, 'confirmed')->assertOk();
    $this->putJson("/api/v1/appointments/{$id}/reminder", ['version' => 5, 'done' => true])->assertOk()->assertJsonPath('data.reminder.done_by', $this->maria->value);
    ($this->status)($id, 'cancelled')->assertOk();
    $this->putJson("/api/v1/appointments/{$id}/reminder", ['version' => 7, 'done' => false])->assertUnprocessable()->assertJsonPath('code', 'REMINDER_NOT_ALLOWED');

    $actions = InTenant::run($this->clinic, static fn (): array => DB::table('shared.audit_log')->where('action', 'like', 'scheduling.appointment_reminder_%')->orderBy('occurred_at')->pluck('action')->all());
    expect($actions)->toContain('scheduling.appointment_reminder_marked', 'scheduling.appointment_reminder_cleared');
});

test('RN-AGE-015: the note is changed or cleared in any status, up to 300 characters', function (): void {
    $id = ($this->book)(AppointmentInput::treatment($this->mariana, ['note' => 'Primeira consulta']));
    ($this->status)($id, 'cancelled')->assertOk();

    $this->putJson("/api/v1/appointments/{$id}/note", ['version' => 2, 'note' => '  Remarcar  depois '])->assertOk()->assertJsonPath('data.note', 'Remarcar depois');
    $this->putJson("/api/v1/appointments/{$id}/note", ['version' => 3, 'note' => str_repeat('d', 301)])->assertUnprocessable()
        ->assertJsonPath('violations.0.code', 'TEXT_TOO_LONG')->assertJsonPath('violations.0.field', 'note');
    $this->putJson("/api/v1/appointments/{$id}/note", ['version' => 3, 'note' => null])->assertOk()->assertJsonPath('data.note', null);
    $this->putJson("/api/v1/appointments/{$id}/note", ['version' => 4])->assertUnprocessable();

    $audit = InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', 'scheduling.appointment_note_changed')->first());
    expect(json_decode($audit->metadata, true))->toBe([]);
});

test('RN-AGE-048: changing an appointment requires schedule.manage', function (): void {
    $id = ($this->book)(AppointmentInput::treatment($this->mariana));
    $juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $granted = array_values(array_diff($this->getJson('/api/v1/me/permissions')->json('data'), ['schedule.manage']));
    $this->putJson("/api/v1/users/{$juliana->value}/permissions", ['permissions' => $granted])->assertNoContent();

    $this->actingAs(CrossTenantProbe::sessionUser($juliana));
    $this->putJson("/api/v1/appointments/{$id}/time", ['version' => 1, 'date' => '2027-01-05', 'start' => '09:00', 'end' => '10:00'])->assertForbidden();
    $this->putJson("/api/v1/appointments/{$id}/status", ['version' => 1, 'status' => 'confirmed'])->assertForbidden();
    $this->putJson("/api/v1/appointments/{$id}/reminder", ['version' => 1, 'done' => true])->assertForbidden();
    $this->putJson("/api/v1/appointments/{$id}/note", ['version' => 1, 'note' => 'x'])->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'schedule.manage');
});

test('ADR-0004: changing an unknown appointment is not found (404)', function (): void {
    $this->putJson('/api/v1/appointments/0193b4c2-0000-7000-8000-00000000dead/status', ['version' => 1, 'status' => 'confirmed'])
        ->assertNotFound()->assertJsonPath('code', 'APPOINTMENT_NOT_FOUND');
});

test('RN-AGE-034: the appointment names who changed the status and marked the reminder, a removed user too (T-188)', function (): void {
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $id = ($this->book)(AppointmentInput::treatment($this->mariana));
    $this->actingAs(CrossTenantProbe::sessionUser($joana));
    ($this->status)($id, 'confirmed')->assertOk();
    $this->actingAs(CrossTenantProbe::sessionUser($this->maria));
    $this->putJson("/api/v1/appointments/{$id}/reminder", ['version' => ($this->version)($id), 'done' => true])->assertOk();
    $this->deleteJson("/api/v1/users/{$joana->value}")->assertNoContent();

    $people = $this->getJson("/api/v1/appointments/{$id}")->assertOk()->json('data.people');

    expect($people)->toHaveCount(2)->toMatchArray([$joana->value => 'Joana Lima', $this->maria->value => 'Maria Teles']);
});
