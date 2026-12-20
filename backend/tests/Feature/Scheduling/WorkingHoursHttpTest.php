<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Scheduling\Application\WorkingHours\ChangeWorkingHours;
use OdontoApp\Scheduling\Application\WorkingHours\GetWorkingHours;
use OdontoApp\Scheduling\Application\WorkingHours\ProfessionalAgendas;
use OdontoApp\Scheduling\Application\WorkingHours\WorkingHoursView;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAgendaRepository;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\ChangeWorkingHoursController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\WorkingHoursController;
use OdontoApp\Scheduling\Interfaces\Http\Requests\WorkingHoursRequest;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\GridInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The grid of a professional's agenda over HTTP (RN-AGE-002, 006, 007, 021, 048):
 * everyone sees it, schedule.configure changes it from a day on.
 */

mutates(
    ChangeWorkingHours::class,
    GetWorkingHours::class,
    ProfessionalAgendas::class,
    WorkingHoursView::class,
    PostgresAgendaRepository::class,
    WorkingHoursController::class,
    ChangeWorkingHoursController::class,
    WorkingHoursRequest::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-20 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    $this->show = fn (Uuid $professional): TestResponse => $this->getJson("/api/v1/agendas/{$professional->value}/working-hours");
    $this->change = fn (Uuid $professional, array $body): TestResponse => $this->putJson("/api/v1/agendas/{$professional->value}/working-hours", $body);
    $this->withoutKeys = function (Uuid $user, array $keys): void {
        $granted = array_values(array_diff(($this->as)($this->maria)->getJson('/api/v1/me/permissions')->json('data'), $keys));
        $this->putJson("/api/v1/users/{$user->value}/permissions", ['permissions' => $granted])->assertNoContent();
    };
});

test('RN-AGE-002: an agenda nobody changed shows the default grid, with no scheduled change', function (): void {
    ($this->as)($this->maria);

    ($this->show)($this->maria)->assertOk()->assertExactJson(['data' => [
        'current' => [
            'effective_from' => null,
            'slot_minutes' => 30,
            'days' => [
                ['weekday' => 1, 'start' => '08:00', 'end' => '19:00'],
                ['weekday' => 2, 'start' => '08:00', 'end' => '19:00'],
                ['weekday' => 3, 'start' => '08:00', 'end' => '19:00'],
                ['weekday' => 4, 'start' => '08:00', 'end' => '19:00'],
                ['weekday' => 5, 'start' => '08:00', 'end' => '19:00'],
            ],
            'weekly_blocks' => [],
        ],
        'scheduled' => [],
    ]]);
});

test('RN-AGE-006: a grid with Saturday 08:00–12:00 and lunch blocked on Monday rules from today, by default', function (): void {
    ($this->as)($this->maria);

    ($this->change)($this->maria, GridInput::of(['weekly_blocks' => [['weekday' => 1, 'start' => '12:30'], ['weekday' => 1, 'start' => '12:00']]]))->assertNoContent();

    ($this->show)($this->maria)->assertOk()->assertExactJson(['data' => [
        'current' => [
            'effective_from' => '2026-12-20',
            'slot_minutes' => 30,
            'days' => [['weekday' => 1, 'start' => '08:00', 'end' => '19:00'], ['weekday' => 6, 'start' => '08:00', 'end' => '12:00']],
            'weekly_blocks' => [['weekday' => 1, 'start' => '12:00'], ['weekday' => 1, 'start' => '12:30']],
        ],
        'scheduled' => [],
    ]]);

    $audit = InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', 'scheduling.working_hours_changed')->sole());
    expect($audit->actor_id)->toBe($this->maria->value)
        ->and(json_decode($audit->metadata, true))->toBe(['effective_from' => '2026-12-20', 'professional_id' => $this->maria->value]);
});

test('RN-AGE-007: a change for a future day is scheduled; today keeps the grid in force', function (): void {
    ($this->as)($this->maria);
    ($this->change)($this->maria, GridInput::of())->assertNoContent();
    ($this->change)($this->maria, ['effective_from' => '2027-01-04', ...GridInput::of(['slot_minutes' => 60, 'days' => [['weekday' => 5, 'start' => '08:00', 'end' => '12:00']]])])->assertNoContent();

    $response = ($this->show)($this->maria)->assertOk();
    expect($response->json('data.current.effective_from'))->toBe('2026-12-20')
        ->and($response->json('data.current.slot_minutes'))->toBe(30)
        ->and($response->json('data.scheduled'))->toBe([[
            'effective_from' => '2027-01-04',
            'slot_minutes' => 60,
            'days' => [['weekday' => 5, 'start' => '08:00', 'end' => '12:00']],
            'weekly_blocks' => [],
        ]]);

    $this->clock->setTo('2027-01-04 08:00:00');
    expect(($this->show)($this->maria)->json('data.current.effective_from'))->toBe('2027-01-04')
        ->and(($this->show)($this->maria)->json('data.scheduled'))->toBe([]);
});

test('RN-AGE-021: a change never starts before today, and every broken field comes back at once', function (): void {
    ($this->as)($this->maria);

    $response = ($this->change)($this->maria, ['effective_from' => '2026-12-19', 'slot_minutes' => 45, 'days' => [['weekday' => 9, 'start' => '08:00', 'end' => '07:00']], 'weekly_blocks' => []])
        ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

    expect(array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations')))->toBe([
        ['SLOT_DURATION_INVALID', 'slot_minutes'],
        ['WEEKDAY_INVALID', 'days.0.weekday'],
        ['WORKING_DAY_END_BEFORE_START', 'days.0.end'],
        ['EFFECTIVE_FROM_IN_PAST', 'effective_from'],
    ]);
    ($this->change)($this->maria, ['effective_from' => '20/12/2026', ...GridInput::of()])
        ->assertUnprocessable()->assertJsonPath('violations.0.code', 'DATE_INVALID')->assertJsonPath('violations.0.field', 'effective_from');
    expect(InTenant::run($this->clinic, static fn (): int => DB::table('scheduling.agendas')->count()))->toBe(0);
});

test('RN-AGE-048: any member of the clinic sees an agenda; changing it requires schedule.configure', function (): void {
    $juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    ($this->withoutKeys)($juliana, ['schedule.configure', 'schedule.manage']);

    ($this->as)($juliana);
    ($this->show)($this->maria)->assertOk()->assertJsonPath('data.current.slot_minutes', 30);
    ($this->change)($this->maria, GridInput::of())->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'schedule.configure');
});

test('RN-AGE-048: a professional without schedule.configure does not change even their own grid', function (): void {
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    ($this->withoutKeys)($rafael, ['schedule.configure']);

    ($this->as)($rafael);
    ($this->change)($rafael, GridInput::of())->assertForbidden();
    ($this->show)($rafael)->assertOk();
});

test('RN-AGE-001: each professional has an agenda of their own', function (): void {
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    ($this->as)($this->maria);

    ($this->change)($rafael, GridInput::of(['slot_minutes' => 15]))->assertNoContent();

    expect(($this->show)($rafael)->json('data.current.slot_minutes'))->toBe(15)
        ->and(($this->show)($this->maria)->json('data.current.slot_minutes'))->toBe(30)
        ->and(($this->show)($this->maria)->json('data.current.effective_from'))->toBeNull();
});

test('RN-AGE-047: a collaborator, a removed professional or an unknown user has no agenda (404)', function (): void {
    $juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    ($this->as)($this->maria);
    $this->deleteJson("/api/v1/users/{$rafael->value}")->assertNoContent();

    foreach ([$juliana, $rafael, new Uuid('0193b4c2-0000-7000-8000-00000000dead')] as $user) {
        ($this->show)($user)->assertNotFound()->assertJsonPath('code', 'PROFESSIONAL_NOT_FOUND');
        ($this->change)($user, GridInput::of())->assertNotFound()->assertJsonPath('code', 'PROFESSIONAL_NOT_FOUND');
    }
});

test('ADR-0004: the agenda of a professional of another clinic is not found (404)', function (): void {
    $other = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'titular.outra@clinica.example');
    ($this->as)($this->maria);

    ($this->show)($other['user'])->assertNotFound();
    ($this->change)($other['user'], GridInput::of())->assertNotFound();
});

test('ADR-0002: only the shape is checked at the edge; a missing slot or days list is a 422', function (): void {
    ($this->as)($this->maria);

    ($this->change)($this->maria, ['days' => 'segunda'])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
    ($this->change)($this->maria, ['slot_minutes' => 30, 'days' => [['weekday' => 1, 'start' => '08:00', 'end' => '12:00', 'room' => 2]], 'weekly_blocks' => []])
        ->assertUnprocessable();
});
