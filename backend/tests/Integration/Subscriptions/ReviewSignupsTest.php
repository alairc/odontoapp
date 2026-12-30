<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Subscriptions\Application\ReviewSignups\ReviewSignups;
use OdontoApp\Subscriptions\Contracts\Accounts\Signups;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSignupRepository;
use OdontoApp\Subscriptions\Infrastructure\Signup\ReviewSignupsCommand;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\Mail\BrokenMailServer;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Subscriptions\SignupInput;

/* The deadlines of the requests (RN-ASS-021, RN-ASS-032, RN-ASS-033). */

mutates(ReviewSignups::class, ReviewSignupsCommand::class, PostgresSignupRepository::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2027-03-01 10:00:00', 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    $this->server = BrokenMailServer::install();
    $this->server->down = false;
    $this->plan = PlanInput::create();
    $this->run = static function (): string {
        Artisan::call('subscriptions:review-signups');

        return trim(Artisan::output());
    };
    $this->rows = static fn (): array => DB::connection('pgsql_backoffice')->table('subscriptions.signups')->get()->keyBy('signup_id')->all();
    $this->notices = static fn (): array => DB::connection('pgsql_system')->table('notifications.platform_email_notices')->orderBy('created_at')->pluck('type')->all();
});

test('RN-ASS-021: a request not confirmed in 7 days is deleted; one in analysis is not', function (): void {
    SignupInput::request($this->plan);
    $pending = SignupInput::pending($this->server, $this->plan, ['document' => ClinicInput::OTHER_CNPJ, 'titular' => ['name' => 'Rafael Couto', 'email' => 'rafael@vivo.example', 'mobile' => '11987654322']]);

    $this->clock->setTo('2027-03-08 09:59:59');
    expect(($this->run)())->toContain('0 expirado(s), 0 sem confirmação apagado(s), 0 com os dados apagados');
    $this->clock->setTo('2027-03-08 10:00:00');
    expect(($this->run)())->toContain('0 expirado(s), 1 sem confirmação apagado(s)')
        ->and(array_keys(($this->rows)()))->toBe([$pending->value]);
});

test('RN-ASS-033: 30 days in analysis expire like a refusal, with the standard message, and the document is free again', function (): void {
    $signup = SignupInput::pending($this->server, $this->plan)->value;

    $this->clock->setTo('2027-03-31 09:59:59');
    ($this->run)();
    expect(($this->rows)()[$signup]->status)->toBe('pending');

    $this->clock->setTo('2027-03-31 10:00:00');
    expect(($this->run)())->toContain('1 expirado(s)')
        ->and(($this->rows)()[$signup])->toMatchObject(['status' => 'expired', 'decided_by' => null, 'rejection_reason' => null])
        ->and(($this->notices)())->toBe(['subscriptions.signup_received', 'subscriptions.signup_refused'])
        ->and(($this->run)())->toContain('0 expirado(s)');

    expect(SignupInput::request($this->plan)->value)->not->toBe($signup);
});

test('RN-ASS-033: every request past its deadline expires in the same run', function (): void {
    SignupInput::pending($this->server, $this->plan);
    SignupInput::pending($this->server, $this->plan, ['document' => ClinicInput::OTHER_CNPJ, 'titular' => ['name' => 'Rafael Couto', 'email' => 'rafael@vivo.example', 'mobile' => '11987654322']]);
    $this->clock->setTo('2027-04-15 10:00:00');

    expect(($this->run)())->toStartWith('subscriptions:review-signups: 2 expirado(s)')
        ->and(array_column(($this->rows)(), 'version'))->toBe([3, 3]);
});

test('RN-ASS-032: 90 days after the decision only the record stays, without personal data', function (): void {
    $rejected = SignupInput::pending($this->server, $this->plan);
    AsOperator::run(static fn () => OnBackofficeRole::run(static fn () => app(Signups::class)->reject($rejected, 'Telefone não atende')));
    $data = ['document', 'clinic', 'titular_name', 'titular_email', 'titular_mobile', 'terms_accepted_ip'];
    $kept = fn (): array => array_filter(array_intersect_key((array) ($this->rows)()[$rejected->value], array_flip($data)), static fn ($value): bool => $value !== null);

    $this->clock->setTo('2027-05-30 09:59:59');
    ($this->run)();
    expect($kept())->toHaveCount(6);

    $this->clock->setTo('2027-05-30 10:00:00');
    expect(($this->run)())->toContain('1 com os dados apagados')
        ->and($kept())->toBe([])
        ->and(($this->rows)()[$rejected->value])->toMatchObject(['status' => 'rejected', 'decided_by' => AsOperator::ID, 'rejection_reason' => 'Telefone não atende'])
        ->and(($this->run)())->toContain('0 com os dados apagados');
});

test('RN-ASS-033: the routine runs every day', function (): void {
    $events = array_filter(app(Schedule::class)->events(), static fn ($event): bool => str_contains((string) $event->command, 'subscriptions:review-signups'));

    expect($events)->toHaveCount(1)->and(array_values($events)[0]->expression)->toBe('15 6 * * *');
});
