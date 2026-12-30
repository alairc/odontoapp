<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\IdentityAccess\Application\Captcha\IssueCaptcha;
use OdontoApp\IdentityAccess\Application\LogIn\LogIn;
use OdontoApp\IdentityAccess\Application\LogIn\LogInCommand;
use OdontoApp\IdentityAccess\Application\LogIn\LoginThrottled;
use OdontoApp\IdentityAccess\Application\LogOut\LogOut;
use OdontoApp\IdentityAccess\Application\Port\AccountStatusReader;
use OdontoApp\IdentityAccess\Application\Port\LoginThrottle;
use OdontoApp\IdentityAccess\Domain\AccountStatus;
use OdontoApp\IdentityAccess\Infrastructure\Account\SubscriptionAccountStatus;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresCredentialDirectory;
use OdontoApp\IdentityAccess\Infrastructure\Security\CacheLoginThrottle;
use OdontoApp\IdentityAccess\Infrastructure\Security\LaravelPasswordHasher;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use Tests\Support\IdentityAccess\Captcha;
use Tests\Support\IdentityAccess\FixedAccountStatus;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\RecordingSessionAuthenticator;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Tenancy\InTenant;

mutates(
    LogIn::class,
    LogOut::class,
    IssueCaptcha::class,
    CacheLoginThrottle::class,
    PostgresCredentialDirectory::class,
    LaravelPasswordHasher::class,
    SubscriptionAccountStatus::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-12 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    config(['identity.captcha.difficulty' => 6]);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->session = RecordingSessionAuthenticator::bind();

    $this->login = fn (string $password = IdentityInput::PASSWORD, string $email = IdentityInput::TITULAR_EMAIL, string $ip = IdentityInput::LOGIN_IP, ?array $captcha = null) => app(LogIn::class)->handle(
        new LogInCommand($email, $password, $ip, $captcha['challenge'] ?? null, $captcha['solution'] ?? null),
    );
    // Wrong passwords, each with a solved captcha (ignored while none is required).
    $this->failLogin = function (int $times): void {
        for ($i = 0; $i < $times; $i++) {
            $captcha = ($this->captcha)();
            expect(Violated::error(fn () => ($this->login)('senha-errada', captcha: $captcha))->errorCode)->toBe('INVALID_CREDENTIALS');
        }
    };
    $this->captcha = function (bool $solved = true): array {
        $challenge = app(IssueCaptcha::class)->handle();

        return [
            'challenge' => $challenge->challenge,
            'solution' => $solved ? Captcha::solve($challenge->challenge, $challenge->difficulty) : Captcha::wrong($challenge->challenge, $challenge->difficulty),
        ];
    };
});

test('RN-IAM-017: the right e-mail and password start a session on a new ID and the login is audited in the clinic', function (): void {
    ($this->login)(email: '  Maria.Teles@SORRISO.example ');

    $audit = InTenant::run($this->account['clinic'], fn () => DB::table('shared.audit_log')->where('action', 'identity.user_logged_in')->first());

    expect($this->session->calls)->toBe(['start:'.$this->account['user']->value])
        ->and($audit->subject_id)->toBe($this->account['user']->value)
        ->and($audit->actor_id)->toBe($this->account['user']->value)
        ->and(Timestamp::parse($audit->occurred_at)->format('Y-m-d H:i:s'))->toBe('2026-12-12 12:00:00');
});

test('RN-IAM-017: a wrong password, an unknown e-mail and a malformed one get the same answer', function (string $email, string $password): void {
    $error = Violated::error(fn () => ($this->login)($password, $email));

    expect($error->errorCode)->toBe('INVALID_CREDENTIALS')
        ->and($error->kind)->toBe(ErrorKind::BusinessRule)
        ->and($error->getMessage())->toBe('E-mail ou senha incorretos.')
        ->and($error->violations)->toBe([])
        ->and($this->session->calls)->toBe([]);
})->with([
    'wrong password' => [IdentityInput::TITULAR_EMAIL, 'Sorriso#Teles2025'],
    'unknown e-mail' => ['ninguem@sorriso.example', IdentityInput::PASSWORD],
    'malformed e-mail' => ['sem-arroba', IdentityInput::PASSWORD],
]);

test('RN-IAM-017: five failures within a minute lock the e-mail on that IP, even for the right password', function (): void {
    ($this->failLogin)(2);
    $this->clock->advance('PT10S');
    ($this->failLogin)(3);
    $this->clock->advance('PT20S');
    $captcha = ($this->captcha)();

    $locked = null;
    try {
        ($this->login)(captcha: $captcha);
    } catch (LoginThrottled $error) {
        $locked = $error;
    }

    // The first failure (at 09:00:00) leaves the window at 09:01:00: 30 s from now.
    expect($locked?->retryAfterSeconds)->toBe(30)
        ->and($this->session->calls)->toBe([]);
});

test('RN-IAM-017: the lock ends when the minute passes, and a right login clears the failures', function (): void {
    ($this->failLogin)(5);
    $this->clock->advance('PT1M');

    ($this->login)(captcha: ($this->captcha)());

    expect($this->session->calls)->toHaveCount(1)
        ->and(app(LoginThrottle::class)->attempts(LogIn::throttleKey(IdentityInput::TITULAR_EMAIL, IdentityInput::LOGIN_IP))->failures)->toBe([]);

    // Without failures, no captcha is asked any more.
    ($this->login)();
    expect($this->session->calls)->toHaveCount(2);
});

test('RN-IAM-017: the lock is per e-mail and IP: another IP still logs in', function (): void {
    ($this->failLogin)(5);

    ($this->login)(ip: '198.51.100.7');

    expect($this->session->calls)->toBe(['start:'.$this->account['user']->value])
        ->and(fn () => ($this->login)())->toThrow(LoginThrottled::class);
});

test('D-032: after three failures the captcha is required, even with the right password', function (): void {
    ($this->failLogin)(3);

    expect(Violated::fields(fn () => ($this->login)()))->toBe([['CAPTCHA_REQUIRED', 'captcha']])
        ->and(Violated::fields(fn () => ($this->login)(captcha: ['challenge' => 'v1.x', 'solution' => null])))->toBe([['CAPTCHA_REQUIRED', 'captcha']])
        ->and(Violated::error(fn () => ($this->login)())->kind)->toBe(ErrorKind::BusinessRule)
        ->and($this->session->calls)->toBe([]);
});

test('D-032: a captcha that is not solved is refused, and does not count as a failed login', function (): void {
    ($this->failLogin)(3);
    $captcha = ($this->captcha)(solved: false);

    expect(Violated::fields(fn () => ($this->login)(captcha: $captcha)))->toBe([['CAPTCHA_INVALID', 'captcha']])
        ->and(app(LoginThrottle::class)->attempts(LogIn::throttleKey(IdentityInput::TITULAR_EMAIL, IdentityInput::LOGIN_IP))->failures)->toHaveCount(3);
});

test('D-032: a solved captcha lets the login through, once', function (): void {
    ($this->failLogin)(3);
    $captcha = ($this->captcha)();
    ($this->login)(captcha: $captcha);
    ($this->failLogin)(3);

    expect(Violated::fields(fn () => ($this->login)(captcha: $captcha)))->toBe([['CAPTCHA_INVALID', 'captcha']])
        ->and($this->session->calls)->toHaveCount(1);
});

test('D-032: failures are forgotten after 15 minutes, and the captcha with them', function (): void {
    ($this->failLogin)(3);
    $this->clock->advance('PT15M');

    ($this->login)();

    expect($this->session->calls)->toHaveCount(1);
});

test('RN-IAM-005: an account that is not active cannot log in, and the message says why', function (AccountStatus $status, string $label): void {
    FixedAccountStatus::bind($status);

    $error = Violated::error(fn () => ($this->login)());

    expect($error->errorCode)->toBe('ACCOUNT_NOT_ACTIVE')
        ->and($error->kind)->toBe(ErrorKind::NotAllowed)
        ->and($error->getMessage())->toBe("Esta conta está {$label}. Fale com o suporte do OdontoApp.")
        ->and($error->reasons[0]->toArray())->toMatchArray(['code' => 'ACCOUNT_STATUS', 'status' => $status->value])
        ->and($this->session->calls)->toBe([])
        ->and(InTenant::run($this->account['clinic'], fn () => DB::table('shared.audit_log')->where('action', 'identity.user_logged_in')->count()))->toBe(0);
})->with([
    'pending' => [AccountStatus::Pending, 'aguardando aprovação'],
    'refused' => [AccountStatus::Refused, 'recusada'],
    'suspended' => [AccountStatus::Suspended, 'suspensa'],
    'closed' => [AccountStatus::Closed, 'encerrada'],
]);

test('RN-IAM-005: the situation of the account is told only to who knows the password (CA-IAM-006)', function (): void {
    FixedAccountStatus::bind(AccountStatus::Suspended);

    expect(Violated::error(fn () => ($this->login)('Sorriso#Teles2025'))->errorCode)->toBe('INVALID_CREDENTIALS');
});

test('RN-IAM-005: an account with late payment still logs in', function (): void {
    FixedAccountStatus::bind(AccountStatus::Delinquent);

    ($this->login)();

    expect($this->session->calls)->toHaveCount(1);
});

test('RN-IAM-005: the situation comes from Subscriptions; an account without plan is active', function (): void {
    expect(app(AccountStatusReader::class))->toBeInstanceOf(SubscriptionAccountStatus::class)
        ->and(InTenant::run($this->account['clinic'], fn () => app(AccountStatusReader::class)->current()->status))->toBe(AccountStatus::Active);
});

test('RN-IAM-017: logging out ends the session', function (): void {
    app(LogOut::class)->handle();

    expect($this->session->calls)->toBe(['end']);
});

test('D-032: the captcha is served by the application with the configured difficulty and two minutes to solve', function (): void {
    $challenge = app(IssueCaptcha::class)->handle();

    expect($challenge->difficulty)->toBe(6)
        ->and($challenge->expiresAt->format('Y-m-d H:i:s'))->toBe('2026-12-12 09:02:00')
        ->and($challenge->challenge)->toMatch('/^v1\.[0-9a-f]{32}\.\d+\.6\.[A-Za-z0-9_-]{43}$/');
});

test('RN-IAM-017: the lock key is the e-mail as typed, without case and outer spaces, plus the IP; neither is kept in clear', function (): void {
    $key = LogIn::throttleKey('  Maria.Teles@SORRISO.example ', IdentityInput::LOGIN_IP);

    expect($key)->toBe(hash('sha256', 'maria.teles@sorriso.example|203.0.113.10'))
        ->and($key)->not->toContain('maria')
        ->and(LogIn::throttleKey('maria.teles@sorriso.example', '198.51.100.7'))->not->toBe($key);
});
