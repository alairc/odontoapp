<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\Backoffice\Application\Login\StartOperatorLogin;
use OdontoApp\Backoffice\Application\Operators\CreateOperator;
use OdontoApp\Backoffice\Application\Operators\DeactivateOperator;
use OdontoApp\Backoffice\Application\Operators\OperatorDirectory;
use OdontoApp\Backoffice\Application\Operators\ResetOperatorPassword;
use OdontoApp\Backoffice\Application\Operators\ResetOperatorSecondFactor;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Backoffice\Application\Session\ConfirmStepUp;
use OdontoApp\Backoffice\Application\Session\GetCurrentOperator;
use OdontoApp\Backoffice\Application\Session\LoggedInOperator;
use OdontoApp\Backoffice\Application\Session\LogOutOperator;
use OdontoApp\Backoffice\Application\Session\RenewOperatorSession;
use OdontoApp\Backoffice\Application\Session\StepUp;
use OdontoApp\Backoffice\Domain\OnboardingStep;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Email;
use Tests\Support\Backoffice\BackofficeFlow;
use Tests\Support\Backoffice\InMemoryOperatorSession;
use Tests\Support\Backoffice\Operators;

mutates(
    ConfirmStepUp::class,
    StepUp::class,
    GetCurrentOperator::class,
    LoggedInOperator::class,
    LogOutOperator::class,
    RenewOperatorSession::class,
    CreateOperator::class,
    DeactivateOperator::class,
    ResetOperatorPassword::class,
    ResetOperatorSecondFactor::class,
    OperatorDirectory::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock(Operators::NOW, 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    $this->session = new InMemoryOperatorSession;
    $this->app->instance(OperatorSession::class, $this->session);
    $this->enrolled = BackofficeFlow::enrolled();
    $this->stored = fn () => app(OperatorRepository::class)->findByEmail(new Email(BackofficeFlow::EMAIL));
    $this->renew = fn (): bool => app(RenewOperatorSession::class)->handle(BackofficeFlow::IP);
});

test('RN-BKO-001: the session shows the operator logged in', function (): void {
    $view = app(GetCurrentOperator::class)->handle();

    expect($view?->email)->toBe(BackofficeFlow::EMAIL)
        ->and($view?->name)->toBe(BackofficeFlow::NAME)
        ->and($view?->id)->toBe(($this->stored)()->id()->value)
        ->and($view?->recoveryCodesLeft)->toBe(10);

    $this->session->end();
    expect(app(GetCurrentOperator::class)->handle())->toBeNull()
        ->and(BackofficeFlow::errorOf(fn () => app(LoggedInOperator::class)->get()))->toBe('OPERATOR_SESSION_ENDED');
});

test('RN-BKO-007: the session ends after 30 minutes without a request', function (): void {
    $this->clock->advance('PT29M59S');
    expect(($this->renew)())->toBeTrue();

    $this->clock->advance('PT29M59S');
    expect(($this->renew)())->toBeTrue();

    $this->clock->advance('PT30M');
    expect(($this->renew)())->toBeFalse()
        ->and($this->session->operator())->toBeNull()
        ->and(BackofficeFlow::lastAudit())->toBe(['backoffice.operator_logged_out', 'operator', null])
        ->and(($this->renew)())->toBeFalse()
        ->and(BackofficeFlow::audit())->toHaveCount(5);
});

test('RN-BKO-007: the session ends 8 hours after the login, even with activity', function (): void {
    for ($minutes = 0; $minutes < 475; $minutes += 25) {
        expect(($this->renew)())->toBeTrue();
        $this->clock->advance('PT25M');
    }

    expect(($this->renew)())->toBeTrue();
    $this->clock->advance('PT5M');

    expect(($this->renew)())->toBeFalse()
        ->and(DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->where('action', 'backoffice.operator_logged_out')->value('metadata'))->toContain('"why": "absolute"');
});

test('RN-BKO-007: the logout is audited with the IP, and twice is harmless', function (): void {
    app(LogOutOperator::class)->handle(BackofficeFlow::IP);
    app(LogOutOperator::class)->handle(BackofficeFlow::IP);

    expect($this->session->operator())->toBeNull()
        ->and(DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->where('action', 'backoffice.operator_logged_out')->get(['ip', 'metadata'])->map(fn (object $row): array => [$row->ip, $row->metadata])->all())
        ->toBe([[BackofficeFlow::IP, '{"why": "operator"}']]);
});

test('RN-BKO-016: a sensitive action asks the code again after 15 minutes', function (): void {
    expect(app(StepUp::class)->isRecent())->toBeTrue();

    $this->clock->advance('PT15M');
    expect(app(StepUp::class)->isRecent())->toBeTrue();

    $this->clock->advance('PT1S');
    expect(app(StepUp::class)->isRecent())->toBeFalse()
        ->and(BackofficeFlow::errorOf(fn () => app(StepUp::class)->assertRecent()))->toBe('STEP_UP_REQUIRED')
        ->and(BackofficeFlow::errorOf(fn () => app(ConfirmStepUp::class)->handle('000000', BackofficeFlow::IP)))->toBe('SECOND_FACTOR_INVALID')
        ->and(($this->stored)()->failedAttempts())->toBe(1);

    app(ConfirmStepUp::class)->handle(BackofficeFlow::code($this->enrolled['secret']), BackofficeFlow::IP);

    expect(app(StepUp::class)->isRecent())->toBeTrue()
        ->and(($this->stored)()->failedAttempts())->toBe(0)
        ->and(BackofficeFlow::lastAudit())->toBe(['backoffice.step_up_confirmed', 'operator', null]);
});

test('RN-BKO-016: without a session there is no step-up', function (): void {
    $this->session->end();

    expect(app(StepUp::class)->isRecent())->toBeFalse()
        ->and(BackofficeFlow::errorOf(fn () => app(ConfirmStepUp::class)->handle('000000', BackofficeFlow::IP)))->toBe('OPERATOR_SESSION_ENDED');
});

test('RN-BKO-008: a deactivated operator loses the session at the next request', function (): void {
    app(DeactivateOperator::class)->handle(BackofficeFlow::EMAIL, '  Saiu da equipe.  ');

    expect(app(GetCurrentOperator::class)->handle())->toBeNull()
        ->and($this->session->operator())->toBeNull()
        ->and(BackofficeFlow::lastAudit())->toBe(['backoffice.operator_deactivated', 'command', 'Saiu da equipe.']);
});

test('RN-BKO-014: a second factor reset by command ends the session and asks a new enrollment', function (): void {
    app(ResetOperatorSecondFactor::class)->handle(BackofficeFlow::EMAIL, 'Perdeu o celular.');

    expect(app(GetCurrentOperator::class)->handle())->toBeNull()
        ->and(($this->stored)()->recoveryCodeHashes())->toBe([])
        ->and(app(StartOperatorLogin::class)->handle(BackofficeFlow::EMAIL, BackofficeFlow::PASSWORD, BackofficeFlow::IP))->toBe(OnboardingStep::EnrollAuthenticator)
        ->and(BackofficeFlow::lastAudit())->toBe(['backoffice.second_factor_reset', 'command', 'Perdeu o celular.']);
});

test('RN-BKO-008: a password reset by command gives a new provisional password', function (): void {
    $provisional = app(ResetOperatorPassword::class)->handle(BackofficeFlow::EMAIL, 'Esqueceu a senha.');

    expect(BackofficeFlow::errorOf(fn () => app(StartOperatorLogin::class)->handle(BackofficeFlow::EMAIL, BackofficeFlow::PASSWORD, BackofficeFlow::IP)))->toBe('INVALID_CREDENTIALS')
        ->and(app(StartOperatorLogin::class)->handle(BackofficeFlow::EMAIL, $provisional->value, BackofficeFlow::IP))->toBe(OnboardingStep::ChangePassword)
        ->and(strlen($provisional->value))->toBe(20)
        ->and(array_slice(BackofficeFlow::audit(), -1))->toBe([['backoffice.operator_password_reset', 'command', 'Esqueceu a senha.']]);
});

test('RN-BKO-010: the operator commands require a reason and an existing operator', function (string $useCase, string $email, string $reason, string $code): void {
    expect(BackofficeFlow::errorOf(fn () => app($useCase)->handle($email, $reason)))->toBe($code)
        ->and(BackofficeFlow::audit())->toHaveCount(4);
})->with([
    'deactivate without reason' => [DeactivateOperator::class, BackofficeFlow::EMAIL, '   ', 'REASON_REQUIRED'],
    'reset password without reason' => [ResetOperatorPassword::class, BackofficeFlow::EMAIL, '', 'REASON_REQUIRED'],
    'reset 2FA without reason' => [ResetOperatorSecondFactor::class, BackofficeFlow::EMAIL, '', 'REASON_REQUIRED'],
    'reason too long' => [DeactivateOperator::class, BackofficeFlow::EMAIL, str_repeat('a', 501), 'REASON_TOO_LONG'],
    'unknown operator' => [DeactivateOperator::class, 'ninguem@odontoapp.example', 'Motivo.', 'OPERATOR_NOT_FOUND'],
    'invalid e-mail' => [ResetOperatorSecondFactor::class, 'não é e-mail', 'Motivo.', 'EMAIL_INVALID'],
]);
