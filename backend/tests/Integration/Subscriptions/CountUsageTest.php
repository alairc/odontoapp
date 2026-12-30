<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use OdontoApp\Patients\Contracts\PatientNumbers;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresPatientNumbers;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAgendaNumbers;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\CountUsage\CountAccountUsage;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountUsage;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountUsageRecord;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountUsage;
use OdontoApp\Subscriptions\Infrastructure\Billing\AccountRoutine;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresAccountUsageStore;
use OdontoApp\Subscriptions\Infrastructure\Usage\CountUsageCommand;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Patients\RemovedDebtor;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/* The daily count of the use of each account (RN-BKO-021, D-095), on the real roles and under RLS. */

mutates(
    CountAccountUsage::class, CountUsageCommand::class, AccountRoutine::class, PostgresAccountUsage::class,
    PostgresAccountUsageStore::class, PostgresPatientNumbers::class, PostgresAgendaNumbers::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2027-01-15 06:30:00', 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $account = IdentityInput::account();
    $this->clinic = $account['clinic'];
    $this->maria = $account['user'];
    $this->mariana = AppointmentInput::patient($this->clinic);
    $this->juliana = AppointmentInput::patient($this->clinic, 'Juliana Prado');
    $this->appointment = function (Uuid $patient, string $date, string $start, string $end, string $status = 'scheduled'): void {
        $id = AppointmentInput::storedTreatment($this->clinic, $this->maria, $patient, $this->maria, $date, $start, $end);
        InTenant::run($this->clinic, static fn () => DB::table('scheduling.appointments')->where('appointment_id', $id->value)->update(['status' => $status]));
    };
    $this->count = static function (): string {
        Artisan::call('subscriptions:count-usage');

        return trim(Artisan::output());
    };
    $this->usage = static fn (Uuid ...$clinics): array => OnBackofficeRole::run(static fn (): array => app(AccountUsage::class)->of(array_values($clinics)));
});

test('RN-BKO-021: the routine counts the patients, the appointments of the month and the storage of each account', function (): void {
    $removed = AppointmentInput::patient($this->clinic, 'Rafael Couto');
    // The month of the clinic: from 01/01 00:00 to 31/01 23:59 in São Paulo.
    ($this->appointment)($this->mariana, '2027-01-01', '00:00', '00:30', 'attended');
    ($this->appointment)($this->mariana, '2027-01-31', '23:00', '23:30');
    ($this->appointment)($this->juliana, '2027-01-10', '09:00', '09:30', 'missed');
    // Out: the months beside it, a cancelled one, a commitment and those of a removed patient.
    ($this->appointment)($this->mariana, '2026-12-31', '23:00', '23:30');
    ($this->appointment)($this->mariana, '2027-02-01', '00:00', '00:30');
    ($this->appointment)($this->mariana, '2027-01-12', '09:00', '09:30', 'cancelled');
    AppointmentInput::storedCommitment($this->clinic, $this->maria, $this->maria, '2027-01-13');
    ($this->appointment)($removed, '2027-01-14', '09:00', '09:30');
    RemovedDebtor::remove($this->clinic, $removed, $this->maria);
    InTenant::run($this->clinic, fn () => DB::table('clinical.exam_storage_usage')->insert(['clinic_id' => $this->clinic->value, 'used_bytes' => 5_368_709_120]));
    $empty = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ, 'tradeName' => 'Clínica Sorriso Vivo']));

    expect(($this->count)())->toBe('subscriptions:count-usage: 2 conta(s) contada(s), 0 com erro.')
        ->and(($this->usage)($this->clinic, $empty))->toEqualCanonicalizing([
            $this->clinic->value => new AccountUsageRecord(2, 3, 5_368_709_120, $this->clock->now()),
            $empty->value => new AccountUsageRecord(0, 0, 0, $this->clock->now()),
        ])
        ->and(array_keys(($this->usage)($empty)))->toBe([$empty->value]);
});

test('RN-BKO-021: the month is the one of the time zone of the clinic', function (): void {
    ($this->appointment)($this->mariana, '2027-01-31', '09:00', '09:30');

    // 01/02 02:30 UTC is still 31/01 in São Paulo.
    $this->clock->setTo('2027-02-01 02:30:00');
    ($this->count)();
    expect(($this->usage)($this->clinic)[$this->clinic->value]->appointmentsInMonth)->toBe(1);

    $this->clock->setTo('2027-02-01 03:00:00');
    ($this->count)();
    expect(($this->usage)($this->clinic)[$this->clinic->value])->toEqual(new AccountUsageRecord(2, 0, 0, $this->clock->now()));
});

test('RN-BKO-021: an account that fails does not stop the others and keeps its last count', function (): void {
    ($this->count)();
    $first = $this->clock->now();
    // Registered later: the account that fails is the first the routine reaches.
    $this->clock->advance('PT1M');
    $other = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ, 'tradeName' => 'Clínica Sorriso Vivo']));
    $this->app->instance(PatientNumbers::class, new class implements PatientNumbers
    {
        private int $calls = 0;

        public function active(): int
        {
            return ++$this->calls === 1 ? throw new RuntimeException('fora do ar') : 7;
        }
    });
    $this->clock->setTo('2027-01-16 06:30:00');

    expect(Artisan::call('subscriptions:count-usage'))->toBe(1)
        ->and(trim(Artisan::output()))->toBe('subscriptions:count-usage: 1 conta(s) contada(s), 1 com erro.')
        ->and(($this->usage)($this->clinic)[$this->clinic->value]->countedAt)->toEqual($first)
        ->and(($this->usage)($other)[$other->value]->patients)->toBe(7);
});

test('RN-BKO-027: the backoffice reads only the totals, and the application never those of other accounts', function (): void {
    ($this->count)();
    $other = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ, 'tradeName' => 'Clínica Sorriso Vivo']));

    expect(fn () => DB::table(PostgresAccountUsage::VIEW)->count())->toThrow(QueryException::class, 'permission denied');
    expect(InTenant::run($other, static fn (): int => DB::table(PostgresAccountUsageStore::TABLE)->count()))->toBe(0)
        ->and(fn () => OnBackofficeRole::run(static fn () => app(PatientNumbers::class)->active()))->toThrow(QueryException::class, 'permission denied');
});

test('RN-BKO-021: an account that does not exist is not counted', function (): void {
    expect(Violated::error(static fn () => app(CountAccountUsage::class)->handle(new Uuid('01936a00-0000-7000-8000-0000000000ff')))->errorCode)->toBe('CLINIC_NOT_FOUND');
});

test('RN-BKO-021: the count runs every day, in the small hours of Brasília', function (): void {
    $events = array_values(array_filter(app(Schedule::class)->events(), static fn ($event): bool => str_contains((string) $event->command, 'subscriptions:count-usage')));

    expect($events)->toHaveCount(1)->and($events[0]->expression)->toBe('30 6 * * *');
});
