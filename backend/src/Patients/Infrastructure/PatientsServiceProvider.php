<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OdontoApp\Patients\Application\Port\PatientDirectory;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Patients\Contracts\PatientNumbers;
use OdontoApp\Patients\Contracts\ReportPatients;
use OdontoApp\Patients\Domain\PatientRepository;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresClinicPatients;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresPatientDirectory;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresPatientNumbers;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresPatientRepository;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresReportPatients;

/** Wiring of the Patients module (ADR-0001 §8). */
final class PatientsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        PatientRepository::class => PostgresPatientRepository::class,
        PatientDirectory::class => PostgresPatientDirectory::class,
        ClinicPatients::class => PostgresClinicPatients::class,
        ReportPatients::class => PostgresReportPatients::class,
        PatientNumbers::class => PostgresPatientNumbers::class,
    ];

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/../Interfaces/Http/routes.php');
        }
    }
}
