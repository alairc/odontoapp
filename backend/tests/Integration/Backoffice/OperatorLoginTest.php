<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\Backoffice\Application\Login\BeginAuthenticatorEnrollment;
use OdontoApp\Backoffice\Application\Login\ChangeProvisionalPassword;
use OdontoApp\Backoffice\Application\Login\CompleteOperatorLogin;
use OdontoApp\Backoffice\Application\Login\ConfirmAuthenticatorEnrollment;
use OdontoApp\Backoffice\Application\Login\GetLoginStep;
use OdontoApp\Backoffice\Application\Login\PendingLogin;
use OdontoApp\Backoffice\Application\Login\SecondFactorAttempt;
use OdontoApp\Backoffice\Application\Login\StartOperatorLogin;
use OdontoApp\Backoffice\Application\Operators\DeactivateOperator;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Backoffice\Domain\OnboardingStep;
use OdontoApp\Backoffice\Domain\Totp;
use OdontoApp\Backoffice\Domain\ValueObject\TotpSecret;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Email;
use Tests\Support\Backoffice\BackofficeFlow;
use Tests\Support\Backoffice\InMemoryOperatorSession;
use Tests\Support\Backoffice\Operators;
use Tests\Support\IdentityAccess\Violated;

mutates(
    StartOperatorLogin::class,
    ChangeProvisionalPassword::class,
    BeginAuthenticatorEnrollment::class,
    ConfirmAuthenticatorEnrollment::class,
    CompleteOperatorLogin::class,
    GetLoginStep::class,
    PendingLogin::class,
    SecondFactorAttempt::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock(Operators::NOW, 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    $this->session = new InMemoryOperatorSession;
    $this->app->instance(OperatorSession::class, $this->session);

    $this->start = fn (string $password = BackofficeFlow::PASSWORD, string $email = BackofficeFlow::EMAIL): OnboardingStep => app(StartOperatorLogin::class)->handle($email, $password, BackofficeFlow::IP);
    $this->code = fn (string $code) => app(CompleteOperatorLogin::class)->handle($code, BackofficeFlow::IP);
    $this->stored = fn () => app(OperatorRepository::class)->findByEmail(new Email(BackofficeFlow::EMAIL));
});

test('RN-BKO-011: the first access changes the password, registers the authenticator and logs in', function (): void {
    $provisional = BackofficeFlow::create();

    expect(($this->start)($provisional))->toBe(OnboardingStep::ChangePassword)
        ->and(app(GetLoginStep::class)->handle())->toBe(OnboardingStep::ChangePassword)
        ->and($this->session->operator())->toBeNull();

    expect(app(ChangeProvisionalPassword::class)->handle(BackofficeFlow::PASSWORD, BackofficeFlow::PASSWORD, BackofficeFlow::IP))->toBe(OnboardingStep::EnrollAuthenticator);

    $enrollment = app(BeginAuthenticatorEnrollment::class)->handle();
    $secret = TotpSecret::fromBase32($enrollment->secret);

    expect($enrollment->accountName)->toBe(BackofficeFlow::EMAIL)
        ->and($enrollment->uri())->toStartWith('otpauth://totp/OdontoApp%20Backoffice:helena.operacao%40odontoapp.example?secret='.$enrollment->secret)
        ->and($enrollment->uri())->toContain('issuer=OdontoApp%20Backoffice&algorithm=SHA1&digits=6&period=30')
        ->and($this->session->operator())->toBeNull();

    $recovery = app(ConfirmAuthenticatorEnrollment::class)->handle(BackofficeFlow::code($secret), BackofficeFlow::IP);
    $operator = ($this->stored)();

    expect($recovery)->toHaveCount(10)
        ->and(array_unique($recovery))->toHaveCount(10)
        ->and($this->session->operator()?->value)->toBe($operator->id()->value)
        ->and($this->session->pending)->toBeNull()
        ->and($operator->mustChangePassword())->toBeFalse()
        ->and($operator->totpConfirmedAt())->toEqual($this->clock->now())
        ->and(app(GetLoginStep::class)->handle())->toBeNull()
        ->and(BackofficeFlow::audit())->toBe([
            ['backoffice.operator_created', 'command', null],
            ['backoffice.operator_password_changed', 'operator', null],
            ['backoffice.second_factor_enabled', 'operator', null],
            ['backoffice.operator_logged_in', 'operator', null],
        ])
        ->and(array_column(BackofficeFlow::attempts(), 1))->toBe(['password_accepted', 'succeeded']);
});

test('RN-BKO-015: the secret is stored encrypted, and the recovery codes only as hashes', function (): void {
    $enrolled = BackofficeFlow::enrolled();
    $row = DB::connection('pgsql_backoffice')->table('backoffice.operators')->first();

    expect($row->totp_secret)->not->toContain($enrolled['secret']->base32())
        ->and($row->totp_secret)->not->toContain(base64_encode($enrolled['secret']->bytes))
        ->and($row->recovery_code_hashes)->not->toContain($enrolled['recovery'][0])
        ->and($row->password_hash)->not->toContain(BackofficeFlow::PASSWORD);
});

test('RN-BKO-009: a returning operator logs in only after the code, on a new session', function (): void {
    $secret = BackofficeFlow::enrolled()['secret'];
    $this->session->end();
    $this->clock->advance('PT1M');

    expect(($this->start)())->toBe(OnboardingStep::EnterCode)
        ->and($this->session->operator())->toBeNull()
        ->and($this->session->pending?->value)->toBe(($this->stored)()->id()->value);

    ($this->code)(BackofficeFlow::code($secret));

    expect($this->session->operator()?->value)->toBe(($this->stored)()->id()->value)
        ->and($this->session->loggedInAt)->toEqual($this->clock->now())
        ->and(($this->stored)()->lastSecondFactorAt())->toEqual($this->clock->now())
        ->and(BackofficeFlow::audit()[4] ?? null)->toBe(['backoffice.operator_logged_in', 'operator', null]);
});

test('RN-BKO-006: a wrong e-mail, a wrong password and a deactivated operator get the same answer', function (string $case): void {
    BackofficeFlow::enrolled();
    $this->session->end();

    $error = match ($case) {
        'wrong e-mail' => BackofficeFlow::errorOf(fn () => ($this->start)(BackofficeFlow::PASSWORD, 'ninguem@odontoapp.example')),
        'invalid e-mail' => BackofficeFlow::errorOf(fn () => ($this->start)(BackofficeFlow::PASSWORD, 'não é e-mail')),
        'wrong password' => BackofficeFlow::errorOf(fn () => ($this->start)('Outra#Senha2026xx')),
        'deactivated' => (function (): string {
            app(DeactivateOperator::class)->handle(BackofficeFlow::EMAIL, 'Saiu da equipe.');

            return BackofficeFlow::errorOf(fn () => ($this->start)());
        })(),
    };

    expect($error)->toBe('INVALID_CREDENTIALS')
        ->and($this->session->pending)->toBeNull()
        ->and(BackofficeFlow::lastAttempt()[1])->toBe($case === 'deactivated' ? 'disabled' : 'password_invalid');
})->with(['wrong e-mail', 'invalid e-mail', 'wrong password', 'deactivated']);

test('CA-BKO-005: five wrong passwords lock the operator for 15 minutes, even with the right one', function (): void {
    BackofficeFlow::enrolled();

    for ($i = 0; $i < 5; $i++) {
        expect(BackofficeFlow::errorOf(fn () => ($this->start)('Errada#Senha2026x')))->toBe('INVALID_CREDENTIALS');
    }

    expect(BackofficeFlow::errorOf(fn () => ($this->start)()))->toBe('OPERATOR_LOCKED')
        ->and($this->session->pending)->toBeNull()
        ->and(BackofficeFlow::lastAttempt())->toBe([BackofficeFlow::EMAIL, 'locked', BackofficeFlow::IP, true]);

    $this->clock->advance('PT14M59S');
    expect(BackofficeFlow::errorOf(fn () => ($this->start)()))->toBe('OPERATOR_LOCKED');

    $this->clock->advance('PT1S');
    expect(($this->start)())->toBe(OnboardingStep::EnterCode);
});

test('CA-BKO-009: wrong codes count for the lock and end the login in progress', function (): void {
    BackofficeFlow::enrolled();
    $this->clock->advance('PT1M');
    ($this->start)();

    for ($i = 0; $i < 4; $i++) {
        expect(BackofficeFlow::errorOf(fn () => ($this->code)('000000')))->toBe('SECOND_FACTOR_INVALID')
            ->and($this->session->pending)->not->toBeNull();
    }

    expect(BackofficeFlow::errorOf(fn () => ($this->code)('000000')))->toBe('SECOND_FACTOR_INVALID')
        ->and($this->session->pending)->toBeNull()
        ->and(($this->stored)()->isLocked($this->clock->now()))->toBeTrue()
        ->and(array_count_values(array_column(BackofficeFlow::attempts(), 1))['code_invalid'])->toBe(5)
        ->and(BackofficeFlow::errorOf(fn () => ($this->start)()))->toBe('OPERATOR_LOCKED');
});

test('RN-BKO-013: a code already used is refused, also in the next login', function (): void {
    $secret = BackofficeFlow::enrolled()['secret'];
    $this->session->end();

    ($this->start)();

    expect(BackofficeFlow::errorOf(fn () => ($this->code)(BackofficeFlow::code($secret))))->toBe('SECOND_FACTOR_INVALID')
        ->and(($this->stored)()->failedAttempts())->toBe(1);

    $this->clock->advance('PT30S');
    ($this->code)(BackofficeFlow::code($secret));

    expect($this->session->operator())->not->toBeNull()
        ->and(($this->stored)()->failedAttempts())->toBe(0);
});

test('RN-BKO-012: a recovery code logs in once', function (): void {
    $recovery = BackofficeFlow::enrolled()['recovery'];
    $this->session->end();
    $this->clock->advance('PT1M');

    ($this->start)();
    ($this->code)(strtoupper($recovery[3]));

    expect($this->session->operator())->not->toBeNull()
        ->and(($this->stored)()->recoveryCodeHashes())->toHaveCount(9);

    $this->session->end();
    ($this->start)();

    expect(BackofficeFlow::errorOf(fn () => ($this->code)($recovery[3])))->toBe('SECOND_FACTOR_INVALID')
        ->and(DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->where('action', 'backoffice.operator_logged_in')->whereRaw("metadata->>'method' = 'recovery_code'")->value('metadata'))
        ->toBe('{"method": "recovery_code", "recovery_codes_left": 9}');
});

test('RN-BKO-009: a step is refused out of order or without a login in progress', function (): void {
    $provisional = BackofficeFlow::create();

    expect(BackofficeFlow::errorOf(fn () => ($this->code)('123456')))->toBe('LOGIN_EXPIRED')
        ->and(app(GetLoginStep::class)->handle())->toBeNull();

    ($this->start)($provisional);

    expect(BackofficeFlow::errorOf(fn () => ($this->code)('123456')))->toBe('LOGIN_STEP_INVALID')
        ->and(BackofficeFlow::errorOf(fn () => app(BeginAuthenticatorEnrollment::class)->handle()))->toBe('LOGIN_STEP_INVALID')
        ->and(BackofficeFlow::errorOf(fn () => app(ConfirmAuthenticatorEnrollment::class)->handle('123456', BackofficeFlow::IP)))->toBe('LOGIN_STEP_INVALID');
});

test('RN-BKO-005: the new password follows the rules and differs from the provisional one', function (string $password, string $confirmation, string $code): void {
    $provisional = BackofficeFlow::create();
    ($this->start)($provisional);

    $password = $password === 'provisional' ? $provisional : $password;
    $confirmation = $confirmation === 'provisional' ? $provisional : $confirmation;

    expect(array_column(Violated::fields(fn () => app(ChangeProvisionalPassword::class)->handle($password, $confirmation, BackofficeFlow::IP)), 0))->toContain($code)
        ->and(($this->stored)()->mustChangePassword())->toBeTrue();
})->with([
    'short' => ['Curta#2026', 'Curta#2026', 'OPERATOR_PASSWORD_TOO_SHORT'],
    'mismatch' => [BackofficeFlow::PASSWORD, 'Outra#Senha2026xxx', 'PASSWORD_CONFIRMATION_MISMATCH'],
    'unchanged' => ['provisional', 'provisional', 'PASSWORD_UNCHANGED'],
]);

test('RN-BKO-011: a wrong code does not activate the authenticator', function (): void {
    ($this->start)(BackofficeFlow::create());
    app(ChangeProvisionalPassword::class)->handle(BackofficeFlow::PASSWORD, BackofficeFlow::PASSWORD, BackofficeFlow::IP);
    $secret = TotpSecret::fromBase32(app(BeginAuthenticatorEnrollment::class)->handle()->secret);
    $wrong = Totp::codeAt($secret, Totp::step($this->clock->now()) + 5);

    expect(BackofficeFlow::errorOf(fn () => app(ConfirmAuthenticatorEnrollment::class)->handle($wrong, BackofficeFlow::IP)))->toBe('SECOND_FACTOR_INVALID')
        ->and(($this->stored)()->totpConfirmedAt())->toBeNull()
        ->and(($this->stored)()->failedAttempts())->toBe(1)
        ->and($this->session->operator())->toBeNull()
        ->and(app(GetLoginStep::class)->handle())->toBe(OnboardingStep::EnrollAuthenticator);
});

test('RN-BKO-011: reloading the enrollment shows the same secret until it is confirmed', function (): void {
    ($this->start)(BackofficeFlow::create());
    app(ChangeProvisionalPassword::class)->handle(BackofficeFlow::PASSWORD, BackofficeFlow::PASSWORD, BackofficeFlow::IP);
    $first = app(BeginAuthenticatorEnrollment::class)->handle()->secret;
    $second = app(BeginAuthenticatorEnrollment::class)->handle()->secret;

    expect($second)->toBe($first)
        ->and(strlen($first))->toBe(32);

    app(ConfirmAuthenticatorEnrollment::class)->handle(BackofficeFlow::code(TotpSecret::fromBase32($first)), BackofficeFlow::IP);
    expect($this->session->operator())->not->toBeNull()
        ->and(BackofficeFlow::errorOf(fn () => app(BeginAuthenticatorEnrollment::class)->handle()))->toBe('LOGIN_EXPIRED');
});
