<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use OdontoApp\Backoffice\Application\Login\StartOperatorLogin;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Domain\OnboardingStep;
use OdontoApp\Backoffice\Domain\OperatorStatus;
use OdontoApp\Backoffice\Interfaces\Console\ErrorReport;
use OdontoApp\Backoffice\Interfaces\Console\OperatorCommand;
use OdontoApp\Backoffice\Interfaces\Console\ResetSecondFactorCommand;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Email;
use Tests\Support\Backoffice\BackofficeFlow;
use Tests\Support\Backoffice\Operators;

/*
 * Operators exist only by command, on the server (RN-BKO-008, ADR-0016 §4):
 * `make backoffice-operator` and `make backoffice-operator-reset-2fa`.
 */

mutates(OperatorCommand::class, ResetSecondFactorCommand::class, ErrorReport::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock(Operators::NOW, 'UTC'));
    $this->stored = fn () => app(OperatorRepository::class)->findByEmail(new Email(BackofficeFlow::EMAIL));
});

test('RN-BKO-008: create shows the provisional password once, and it opens the first access', function (): void {
    $exit = Artisan::call('backoffice:operator', ['action' => 'create', '--email' => BackofficeFlow::EMAIL, '--name' => BackofficeFlow::NAME]);
    $output = Artisan::output();

    expect($exit)->toBe(0)
        ->and($output)->toContain('Operador criado.')
        ->and(preg_match('/Senha provisória \(mostrada só agora\): (\S{20})/', $output, $match))->toBe(1)
        ->and(app(StartOperatorLogin::class)->handle(BackofficeFlow::EMAIL, $match[1], '127.0.0.1'))->toBe(OnboardingStep::ChangePassword)
        ->and(BackofficeFlow::audit()[0])->toBe(['backoffice.operator_created', 'command', null]);
});

test('RN-BKO-008: create refuses an invalid e-mail and name, and a repeated e-mail', function (): void {
    expect(Artisan::call('backoffice:operator', ['action' => 'create', '--email' => 'não é e-mail', '--name' => '']))->toBe(1)
        ->and(Artisan::output())->toContain('(VALIDATION_FAILED)')->toContain('  - email: ')->toContain('  - name: ');

    BackofficeFlow::create();

    expect(Artisan::call('backoffice:operator', ['action' => 'create', '--email' => BackofficeFlow::EMAIL, '--name' => BackofficeFlow::NAME]))->toBe(1)
        ->and(Artisan::output())->toContain('Já existe um operador com este e-mail. (OPERATOR_EMAIL_IN_USE)');
});

test('RN-BKO-008: deactivate and reset-password require a reason, which goes to the audit', function (): void {
    BackofficeFlow::create();

    expect(Artisan::call('backoffice:operator', ['action' => 'deactivate', '--email' => BackofficeFlow::EMAIL]))->toBe(1)
        ->and(Artisan::output())->toContain('Informe o motivo. (REASON_REQUIRED)')->toContain('  - reason: ')
        ->and(($this->stored)()->status())->toBe(OperatorStatus::Active);

    expect(Artisan::call('backoffice:operator', ['action' => 'reset-password', '--email' => BackofficeFlow::EMAIL, '--reason' => 'Esqueceu a senha.']))->toBe(0)
        ->and(Artisan::output())->toContain('Senha redefinida.')->toContain('Senha provisória (mostrada só agora): ');

    expect(Artisan::call('backoffice:operator', ['action' => 'deactivate', '--email' => BackofficeFlow::EMAIL, '--reason' => 'Saiu da equipe.']))->toBe(0)
        ->and(Artisan::output())->toContain('Operador desativado.')
        ->and(($this->stored)()->status())->toBe(OperatorStatus::Disabled)
        ->and(array_slice(BackofficeFlow::audit(), 1))->toBe([
            ['backoffice.operator_password_reset', 'command', 'Esqueceu a senha.'],
            ['backoffice.operator_deactivated', 'command', 'Saiu da equipe.'],
        ]);
});

test('RN-BKO-008: an unknown action or operator is refused', function (): void {
    expect(Artisan::call('backoffice:operator', ['action' => 'promote', '--email' => BackofficeFlow::EMAIL]))->toBe(1)
        ->and(Artisan::output())->toContain('Ação desconhecida')
        ->and(Artisan::call('backoffice:operator', ['action' => 'deactivate', '--email' => 'ninguem@odontoapp.example', '--reason' => 'Motivo.']))->toBe(1)
        ->and(Artisan::output())->toContain('(OPERATOR_NOT_FOUND)');
});

test('RN-BKO-014: reset-2fa clears the authenticator, with a reason in the audit', function (): void {
    BackofficeFlow::enrolled();

    expect(Artisan::call('backoffice:operator-reset-2fa', ['--email' => BackofficeFlow::EMAIL]))->toBe(1)
        ->and(Artisan::output())->toContain('(REASON_REQUIRED)')
        ->and(($this->stored)()->totpConfirmedAt())->not->toBeNull();

    expect(Artisan::call('backoffice:operator-reset-2fa', ['--email' => BackofficeFlow::EMAIL, '--reason' => 'Perdeu o celular.']))->toBe(0)
        ->and(Artisan::output())->toContain('Autenticador redefinido.')
        ->and(($this->stored)()->totpConfirmedAt())->toBeNull()
        ->and(BackofficeFlow::lastAudit())->toBe(['backoffice.second_factor_reset', 'command', 'Perdeu o celular.']);
});

test('CA-BKO-007: no route creates, deactivates or resets an operator', function (): void {
    $actions = array_map(
        static fn (Illuminate\Routing\Route $route): string => (string) $route->getActionName(),
        Route::getRoutes()->getRoutes(),
    );

    expect(array_filter($actions, static fn (string $action): bool => str_contains($action, 'Backoffice\\Application\\Operators')
        || str_contains($action, 'OperatorCommand')
        || str_contains($action, 'ResetSecondFactorCommand')))->toBe([])
        ->and(array_filter(array_map(static fn (Illuminate\Routing\Route $route): string => $route->uri(), Route::getRoutes()->getRoutes()), static fn (string $uri): bool => preg_match('/operador|operator|2fa/i', $uri) === 1))->toBe([]);
});
