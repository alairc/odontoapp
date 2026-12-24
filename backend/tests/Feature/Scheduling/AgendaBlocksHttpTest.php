<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Scheduling\Application\Appointments\AffectedAppointments;
use OdontoApp\Scheduling\Application\Blocks\AgendaBlockView;
use OdontoApp\Scheduling\Application\Blocks\CreateAgendaBlock;
use OdontoApp\Scheduling\Application\Blocks\ListAgendaBlocks;
use OdontoApp\Scheduling\Application\Blocks\RemoveAgendaBlock;
use OdontoApp\Scheduling\Contracts\PatientAppointments;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAgendaBlockRepository;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresPatientAppointments;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AgendaBlocksController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\CreateAgendaBlockController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\RemoveAgendaBlockController;
use OdontoApp\Scheduling\Interfaces\Http\Requests\AgendaBlockRequest;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Scheduling\GridInput;
use Tests\Support\Tenancy\InTenant;

/*
 * One-off blocks (RN-AGE-020, 022, 023) and the appointments a new grid no
 * longer takes (RN-AGE-007, D-064). Today is Sunday, 2026-12-20, 09:00 in São
 * Paulo; Monday 2027-01-04 is inside the default grid.
 */

mutates(
    CreateAgendaBlock::class,
    ListAgendaBlocks::class,
    RemoveAgendaBlock::class,
    AgendaBlockView::class,
    AffectedAppointments::class,
    PostgresAgendaBlockRepository::class,
    PostgresPatientAppointments::class,
    CreateAgendaBlockController::class,
    AgendaBlocksController::class,
    RemoveAgendaBlockController::class,
    AgendaBlockRequest::class,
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
    $this->block = fn (array $body, ?Uuid $professional = null): TestResponse => $this->postJson('/api/v1/agendas/'.($professional ?? $this->maria)->value.'/blocks', $body);
    $this->book = fn (array $body): TestResponse => $this->postJson("/api/v1/agendas/{$this->maria->value}/appointments", $body);
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
});

test('RN-AGE-022: a block from one day to another, at some hours, with a reason, refuses appointments in it (RN-AGE-020)', function (): void {
    $response = ($this->block)(['from' => '2027-01-04', 'to' => '2027-01-05', 'start' => '14:00', 'end' => '16:00', 'reason' => 'Congresso'])->assertCreated();
    $id = $response->json('data.id');

    expect($response->json())->toBe(['data' => [
        'id' => $id,
        'professional_id' => $this->maria->value,
        'from' => '2027-01-04',
        'to' => '2027-01-05',
        'start' => '14:00',
        'end' => '16:00',
        'reason' => 'Congresso',
    ], 'affected' => []]);

    ($this->book)(AppointmentInput::commitment(['date' => '2027-01-05', 'start' => '15:30', 'end' => '16:30']))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'SLOT_BLOCKED')
        ->assertJsonPath('reasons', [[
            'code' => 'SLOT_BLOCKED',
            'message' => 'Este horário está bloqueado na agenda.',
            'block_id' => $id,
            'date' => '2027-01-05',
            'start' => '14:00',
            'end' => '16:00',
            'reason' => 'Congresso',
        ]]);
    ($this->book)(AppointmentInput::commitment(['date' => '2027-01-05', 'start' => '16:00', 'end' => '16:30']))->assertCreated();
    ($this->book)(AppointmentInput::commitment(['date' => '2027-01-05', 'start' => '13:30', 'end' => '14:00']))->assertCreated();
    ($this->book)(AppointmentInput::commitment(['date' => '2027-01-06', 'start' => '14:00', 'end' => '15:00']))->assertCreated();

    $audit = InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', 'scheduling.agenda_block_created')->sole());
    expect($audit->subject_id)->toBe($id)
        ->and(json_decode($audit->metadata, true))->toBe(['to' => '2027-01-05', 'from' => '2027-01-04', 'professional_id' => $this->maria->value]);
});

test('RN-AGE-022: without hours the block takes the whole day; without an end date, only the first day', function (): void {
    ($this->block)(['from' => '2027-01-04'])->assertCreated()
        ->assertJsonPath('data.to', '2027-01-04')->assertJsonPath('data.start', null)->assertJsonPath('data.end', null)->assertJsonPath('data.reason', null);

    ($this->book)(AppointmentInput::commitment(['start' => '18:30', 'end' => '19:00']))
        ->assertJsonPath('code', 'SLOT_BLOCKED')->assertJsonPath('reasons.0.start', '00:00')->assertJsonPath('reasons.0.end', '23:59');
    ($this->book)(AppointmentInput::commitment(['date' => '2027-01-05']))->assertCreated();
});

test('RN-AGE-023: blocking over active appointments is allowed and lists them; they stay booked', function (): void {
    $treatment = ($this->book)(AppointmentInput::treatment($this->mariana))->assertCreated()->json('data.id');
    $cancelled = ($this->book)(AppointmentInput::commitment(['start' => '10:00', 'end' => '10:30']))->assertCreated()->json('data.id');
    $this->putJson("/api/v1/appointments/{$cancelled}/status", ['version' => 1, 'status' => 'cancelled'])->assertOk();
    ($this->book)(AppointmentInput::commitment(['start' => '11:00', 'end' => '11:30']))->assertCreated();

    ($this->block)(['from' => '2027-01-04', 'start' => '09:30', 'end' => '11:00', 'reason' => 'Manutenção da cadeira'])->assertCreated()
        ->assertJsonPath('affected', [[
            'id' => $treatment,
            'professional_id' => $this->maria->value,
            'kind' => 'treatment',
            'patient_id' => $this->mariana->value,
            'patient_name' => 'Mariana Lopes',
            'description' => null,
            'date' => '2027-01-04',
            'start' => '09:00',
            'end' => '10:00',
            'status' => 'scheduled',
            'problems' => ['SLOT_BLOCKED'],
        ]]);

    $this->getJson("/api/v1/appointments/{$treatment}")->assertJsonPath('data.status', 'scheduled');
});

test('RN-AGE-022: every broken field of a block comes back at once', function (): void {
    expect(($this->codes)(($this->block)(['from' => '2026-12-19', 'to' => '2026-12-18', 'start' => '10:00', 'reason' => str_repeat('r', 301)])->assertUnprocessable()))->toBe([
        ['TEXT_TOO_LONG', 'reason'],
        ['BLOCK_HOURS_INCOMPLETE', 'end'],
        ['BLOCK_DATES_INVERTED', 'to'],
        ['BLOCK_IN_PAST', 'from'],
    ])
        ->and(($this->codes)(($this->block)(['from' => '2027-01-04', 'start' => '12:00', 'end' => '11:00'])->assertUnprocessable()))->toBe([['BLOCK_END_BEFORE_START', 'end']])
        ->and(($this->codes)(($this->block)(['from' => '2027-01-04', 'end' => '11:00'])->assertUnprocessable()))->toBe([['BLOCK_HOURS_INCOMPLETE', 'start']])
        ->and(($this->codes)(($this->block)(['from' => '2027-01-04', 'to' => '2028-01-05'])->assertUnprocessable()))->toBe([['BLOCK_TOO_LONG', 'to']])
        ->and(($this->codes)(($this->block)(['from' => '04/01/2027', 'start' => '9h', 'end' => '10:00'])->assertUnprocessable()))->toBe([['DATE_INVALID', 'from'], ['TIME_INVALID', 'start']]);

    ($this->block)(['from' => '2027-01-04', 'to' => '2028-01-04'])->assertCreated();
    ($this->block)(['from' => '2026-12-20'])->assertCreated();
});

test('RN-AGE-022: the blocks not over yet are listed by start, and a removed block frees its hours', function (): void {
    $later = ($this->block)(['from' => '2027-02-01', 'reason' => 'Férias'])->assertCreated()->json('data.id');
    $first = ($this->block)(['from' => '2027-01-04', 'start' => '09:00', 'end' => '10:00'])->assertCreated()->json('data.id');
    ($this->block)(['from' => '2026-12-21'])->assertCreated();

    $this->clock->setTo('2026-12-22 08:00:00');
    expect(array_column($this->getJson("/api/v1/agendas/{$this->maria->value}/blocks")->assertOk()->json('data'), 'id'))->toBe([$first, $later]);

    $this->deleteJson("/api/v1/agenda-blocks/{$first}")->assertNoContent();
    ($this->book)(AppointmentInput::commitment())->assertCreated();
    $this->deleteJson("/api/v1/agenda-blocks/{$first}")->assertNotFound()->assertJsonPath('code', 'BLOCK_NOT_FOUND');
    expect(InTenant::run($this->clinic, static fn (): int => DB::table('shared.audit_log')->where('action', 'scheduling.agenda_block_removed')->count()))->toBe(1);
});

test('RN-AGE-048: anyone sees the blocks; creating and removing them requires schedule.configure', function (): void {
    $id = ($this->block)(['from' => '2027-01-04'])->assertCreated()->json('data.id');
    $juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $granted = array_values(array_diff($this->getJson('/api/v1/me/permissions')->json('data'), ['schedule.configure', 'schedule.manage']));
    $this->putJson("/api/v1/users/{$juliana->value}/permissions", ['permissions' => $granted])->assertNoContent();

    $this->actingAs(CrossTenantProbe::sessionUser($juliana));
    $this->getJson("/api/v1/agendas/{$this->maria->value}/blocks")->assertOk()->assertJsonPath('data.0.id', $id);
    ($this->block)(['from' => '2027-01-05'])->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'schedule.configure');
    $this->deleteJson("/api/v1/agenda-blocks/{$id}")->assertForbidden();
});

test('RN-AGE-047: a collaborator or a removed professional has no agenda to block (404)', function (): void {
    $juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria);

    ($this->block)(['from' => '2027-01-04'], $juliana)->assertNotFound()->assertJsonPath('code', 'PROFESSIONAL_NOT_FOUND');
    $this->getJson("/api/v1/agendas/{$juliana->value}/blocks")->assertNotFound();
});

test('CA-AGE-010: shortening Friday to 08:00–12:00 from a day on keeps the 15:00 treatment and lists it (RN-AGE-007)', function (): void {
    $friday = ($this->book)(AppointmentInput::treatment($this->mariana, ['date' => '2027-01-08', 'start' => '15:00', 'end' => '16:00']))->assertCreated()->json('data.id');
    $before = ($this->book)(AppointmentInput::commitment(['date' => '2027-01-01', 'start' => '15:00', 'end' => '15:30']))->assertCreated()->json('data.id');
    ($this->book)(AppointmentInput::commitment(['date' => '2027-01-08', 'start' => '09:00', 'end' => '09:30']))->assertCreated();

    $this->putJson("/api/v1/agendas/{$this->maria->value}/working-hours", [
        'effective_from' => '2027-01-04',
        ...GridInput::of(['days' => [['weekday' => 5, 'start' => '08:00', 'end' => '12:00']]]),
    ])->assertOk()->assertExactJson(['data' => ['affected' => [[
        'id' => $friday,
        'professional_id' => $this->maria->value,
        'kind' => 'treatment',
        'patient_id' => $this->mariana->value,
        'patient_name' => 'Mariana Lopes',
        'description' => null,
        'date' => '2027-01-08',
        'start' => '15:00',
        'end' => '16:00',
        'status' => 'scheduled',
        'problems' => ['OUTSIDE_WORKING_HOURS'],
    ]]]]);

    $this->getJson("/api/v1/appointments/{$friday}")->assertOk()->assertJsonPath('data.status', 'scheduled');
    $this->getJson("/api/v1/appointments/{$before}")->assertOk();
});

test('D-064: a longer slot lists the appointments off its limits; a new weekly block lists the ones under it', function (): void {
    $offSlot = ($this->book)(AppointmentInput::commitment(['start' => '09:30', 'end' => '10:00']))->assertCreated()->json('data.id');
    ($this->book)(AppointmentInput::commitment(['start' => '11:00', 'end' => '12:00']))->assertCreated();
    $lunch = ($this->book)(AppointmentInput::commitment(['start' => '13:00', 'end' => '14:00']))->assertCreated()->json('data.id');

    $response = $this->putJson("/api/v1/agendas/{$this->maria->value}/working-hours", GridInput::of([
        'slot_minutes' => 60,
        'weekly_blocks' => [['weekday' => 1, 'start' => '13:00']],
    ]))->assertOk();

    expect(array_map(static fn (array $a): array => [$a['id'], $a['problems']], $response->json('data.affected')))->toBe([
        [$offSlot, ['TIME_OFF_SLOT']],
        [$lunch, ['SLOT_BLOCKED']],
    ]);
});

test('T-157: the patient\'s active appointments ahead are listed for other modules, by start', function (): void {
    $this->clock->setTo('2027-01-04 09:30:00');
    ($this->book)(AppointmentInput::treatment($this->mariana, ['date' => '2027-01-05', 'start' => '10:00', 'end' => '10:30']))->assertCreated();
    $first = ($this->book)(AppointmentInput::treatment($this->mariana, ['date' => '2027-01-04', 'start' => '10:00', 'end' => '10:30']))->assertCreated()->json('data.id');
    ($this->book)(AppointmentInput::treatment($this->mariana, ['start' => '09:00', 'end' => '09:30', 'confirmations' => ['APPOINTMENT_IN_PAST']]))->assertCreated();

    $upcoming = InTenant::run($this->clinic, fn (): array => app(PatientAppointments::class)->upcoming($this->mariana, $this->clock->now()));

    expect($upcoming)->toHaveCount(2)
        ->and($upcoming[0]->appointmentId->value)->toBe($first)
        ->and($upcoming[0]->professionalId)->toEqual($this->maria)
        ->and($upcoming[0]->startsAt)->toEqual(new DateTimeImmutable('2027-01-04 13:00:00+00:00'))
        ->and($upcoming[0]->endsAt)->toEqual(new DateTimeImmutable('2027-01-04 13:30:00+00:00'));
});
