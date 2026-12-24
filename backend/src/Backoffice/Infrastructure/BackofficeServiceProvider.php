<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Infrastructure;

use Filament\Auth\Http\Controllers\LogoutController;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;
use OdontoApp\Backoffice\Application\Port\BackofficeAudit;
use OdontoApp\Backoffice\Application\Port\BackofficeTransaction;
use OdontoApp\Backoffice\Application\Port\LoginAttemptLog;
use OdontoApp\Backoffice\Application\Port\OperatorPasswordHasher;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Backoffice\Application\Port\SecretCipher;
use OdontoApp\Backoffice\Application\Session\BackofficeOperatorGate;
use OdontoApp\Backoffice\Infrastructure\Auth\LaravelOperatorSession;
use OdontoApp\Backoffice\Infrastructure\Auth\OperatorUserProvider;
use OdontoApp\Backoffice\Infrastructure\Persistence\PostgresBackofficeAudit;
use OdontoApp\Backoffice\Infrastructure\Persistence\PostgresBackofficeTransaction;
use OdontoApp\Backoffice\Infrastructure\Persistence\PostgresLoginAttemptLog;
use OdontoApp\Backoffice\Infrastructure\Persistence\PostgresOperatorRepository;
use OdontoApp\Backoffice\Infrastructure\Security\LaravelOperatorPasswordHasher;
use OdontoApp\Backoffice\Infrastructure\Security\TotpKeyCipher;
use OdontoApp\Backoffice\Interfaces\Console\OperatorCommand;
use OdontoApp\Backoffice\Interfaces\Console\ResetSecondFactorCommand;
use OdontoApp\Backoffice\Interfaces\Filament\BackofficePanelProvider;
use OdontoApp\Backoffice\Interfaces\Http\Controllers\OperatorLogoutController;
use OdontoApp\Backoffice\Interfaces\Http\Middleware\GuardBackofficeHost;
use OdontoApp\Shared\Application\Authorization\OperatorGate;

/**
 * Wiring of the Backoffice module (ADR-0016): ports on the odonto_backoffice
 * connection, the "backoffice" guard, the panel, the host guard before any
 * session, and the operator commands.
 */
final class BackofficeServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        OperatorRepository::class => PostgresOperatorRepository::class,
        LoginAttemptLog::class => PostgresLoginAttemptLog::class,
        BackofficeAudit::class => PostgresBackofficeAudit::class,
        BackofficeTransaction::class => PostgresBackofficeTransaction::class,
        OperatorPasswordHasher::class => LaravelOperatorPasswordHasher::class,
        // Resolves the guard and the session store of the request at each call.
        OperatorSession::class => LaravelOperatorSession::class,
    ];

    /** @var array<class-string, class-string> */
    public array $bindings = [
        // "Sair" goes through the use case and the audit (RN-BKO-010).
        LogoutController::class => OperatorLogoutController::class,
        // The operator of each request, for the use cases marked #[RequiresOperator] (T-099).
        OperatorGate::class => BackofficeOperatorGate::class,
    ];

    public function register(): void
    {
        $this->app->singleton(SecretCipher::class, static function (Application $app): TotpKeyCipher {
            $config = $app->make('config');

            return new TotpKeyCipher($config->get('backoffice.totp_key'), $config->get('app.key'));
        });

        $this->app->register(BackofficePanelProvider::class);
    }

    public function boot(): void
    {
        Auth::provider('backoffice_operators', static fn (Application $app): OperatorUserProvider => $app->make(OperatorUserProvider::class));

        // Global, for every request (RN-BKO-001 to 004): after TrustProxies, so the
        // IP is the one a trusted proxy reports, and before the session, which
        // starts in the route group.
        $kernel = $this->app->make(Kernel::class);
        if ($kernel instanceof HttpKernel) {
            $kernel->pushMiddleware(GuardBackofficeHost::class);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([OperatorCommand::class, ResetSecondFactorCommand::class]);
        }
    }
}
