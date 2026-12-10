<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use OdontoApp\Shared\Application\Tenant\TenantContext;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Infrastructure\Tenant\DatabaseTenantContext;
use OdontoApp\Shared\Infrastructure\Time\TenantClock;

/**
 * Bindings of the shared kernel (ADR-0001 §6), loaded from config/modules.php.
 */
final class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DatabaseTenantContext::class, static function ($app): DatabaseTenantContext {
            $database = $app->make(DatabaseManager::class);

            return new DatabaseTenantContext($database, $database->getDefaultConnection());
        });
        $this->app->alias(DatabaseTenantContext::class, TenantContext::class);

        $this->app->singleton(Clock::class, TenantClock::class);
    }

    public function boot(): void
    {
        $this->keepClinicOnConnection();
        $this->clearClinicBetweenJobs();

        $this->app->terminating(fn () => $this->tenant()->leave());
    }

    /** app.clinic_id belongs to the database session: write it whenever the connection opens. */
    private function keepClinicOnConnection(): void
    {
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event): void {
            $tenant = $this->tenant();

            if ($event->connectionName === $tenant->connectionName()) {
                $tenant->applyTo($event->connection);
            }
        });
    }

    /** Workers are long-lived: a job never inherits the clinic of the previous one (ADR-0004 §3). */
    private function clearClinicBetweenJobs(): void
    {
        Event::listen([JobProcessing::class, JobProcessed::class, JobExceptionOccurred::class], function (): void {
            $this->tenant()->leave();
        });
    }

    private function tenant(): DatabaseTenantContext
    {
        return $this->app->make(DatabaseTenantContext::class);
    }
}
