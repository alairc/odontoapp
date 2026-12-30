<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OdontoApp\Clinics\Application\Documents\CurrentClinicDocumentHeaders;
use OdontoApp\Clinics\Contracts\Accounts\AccountRegistration;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\Clinics\Contracts\Documents\ClinicDocumentHeaders;
use OdontoApp\Clinics\Domain\ClinicRepository;
use OdontoApp\Clinics\Domain\Documents\DocumentSettingsRepository;
use OdontoApp\Clinics\Domain\Logo\ClinicLogoRepository;
use OdontoApp\Clinics\Infrastructure\Accounts\PostgresAccountRegistration;
use OdontoApp\Clinics\Infrastructure\Accounts\PostgresClinicAccounts;
use OdontoApp\Clinics\Infrastructure\Persistence\PostgresClinicDirectory;
use OdontoApp\Clinics\Infrastructure\Persistence\PostgresClinicLogoRepository;
use OdontoApp\Clinics\Infrastructure\Persistence\PostgresClinicRepository;
use OdontoApp\Clinics\Infrastructure\Persistence\PostgresDocumentSettingsRepository;

/** Wiring of the Clinics module (ADR-0001 §8). */
final class ClinicsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        ClinicRepository::class => PostgresClinicRepository::class,
        ClinicDirectory::class => PostgresClinicDirectory::class,
        AccountRegistration::class => PostgresAccountRegistration::class,
        ClinicLogoRepository::class => PostgresClinicLogoRepository::class,
        DocumentSettingsRepository::class => PostgresDocumentSettingsRepository::class,
        ClinicDocumentHeaders::class => CurrentClinicDocumentHeaders::class,
    ];

    /** @var array<class-string, class-string> */
    public array $bindings = [
        // Not a singleton: the use cases behind it take the operator of each request.
        ClinicAccounts::class => PostgresClinicAccounts::class,
    ];

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/../Interfaces/Http/routes.php');
        }
    }
}
