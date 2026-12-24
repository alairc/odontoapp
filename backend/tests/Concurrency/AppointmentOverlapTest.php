<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAppointmentRepository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Scheduling\StaleAppointmentRepository;
use Tests\Support\Tenancy\InTenant;

/*
 * CA-AGE-003, T-156: two requests for the same time can both find it free; the
 * exclusion constraint of scheduling.appointments keeps exactly one. The
 * request that lost the race is played by a reading that did not see the
 * other booking yet, and a second connection plays the other request.
 */

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-20 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];

    config(['database.connections.pgsql_app_other' => config('database.connections.pgsql')]);
    $this->other = DB::connection('pgsql_app_other');
    $this->other->statement("select set_config('app.clinic_id', ?, false)", [$this->clinic->value]);
    $this->insert = fn (string $start, string $end, string $status = 'scheduled', ?Uuid $professional = null) => $this->other->table('scheduling.appointments')->insert([
        'appointment_id' => Uuid::generate($this->clock)->value,
        'clinic_id' => $this->clinic->value,
        'professional_id' => ($professional ?? $this->maria)->value,
        'kind' => 'commitment',
        'description' => 'Reunião com o laboratório',
        'starts_at' => "2027-01-04 {$start}:00-03:00",
        'ends_at' => "2027-01-04 {$end}:00-03:00",
        'status' => $status,
        'created_by' => $this->maria->value,
        'version' => 1,
        'created_at' => '2026-12-20 12:00:00+00',
        'updated_at' => '2026-12-20 12:00:00+00',
    ]);
});

afterEach(function (): void {
    DB::purge('pgsql_app_other');
});

test('CA-AGE-003: of two requests for the same time, exactly one is booked; the other gets APPOINTMENT_CONFLICT', function (): void {
    $this->app->instance(AppointmentRepository::class, new StaleAppointmentRepository(app(PostgresAppointmentRepository::class)));
    ($this->insert)('09:00', '10:00');
    $this->actingAs(CrossTenantProbe::sessionUser($this->maria));

    $this->postJson("/api/v1/agendas/{$this->maria->value}/appointments", AppointmentInput::commitment(['start' => '09:30', 'end' => '10:30']))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'APPOINTMENT_CONFLICT');

    expect(InTenant::run($this->clinic, static fn (): int => DB::table('scheduling.appointments')->count()))->toBe(1)
        ->and(InTenant::run($this->clinic, static fn (): int => DB::table('shared.audit_log')->where('action', 'scheduling.appointment_scheduled')->count()))->toBe(0);
});

test('T-156: the database refuses an active overlap on the same agenda, whoever writes it', function (): void {
    ($this->insert)('09:00', '10:00');

    expect(fn () => ($this->insert)('09:30', '10:00'))->toThrow(QueryException::class, 'appointments_no_overlap');
});

test('T-156: the end is exclusive, and cancelled, missed or other agendas never conflict (RN-AGE-004, RN-AGE-032)', function (): void {
    $rafael = IdentityInput::professionalOf($this->clinic, $this->maria);

    ($this->insert)('09:00', '10:00', 'cancelled');
    ($this->insert)('09:00', '10:00', 'missed');
    ($this->insert)('09:00', '10:00');
    ($this->insert)('10:00', '10:30', 'confirmed');
    ($this->insert)('08:30', '09:00', 'attended');
    ($this->insert)('09:00', '10:00', 'scheduled', $rafael);

    expect($this->other->table('scheduling.appointments')->count())->toBe(6)
        ->and(fn () => ($this->insert)('09:59', '10:01', 'attended'))->toThrow(QueryException::class, 'appointments_no_overlap');
});
