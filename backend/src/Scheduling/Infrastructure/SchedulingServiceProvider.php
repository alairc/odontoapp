<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OdontoApp\Scheduling\Contracts\AgendaNumbers;
use OdontoApp\Scheduling\Contracts\PatientAppointments;
use OdontoApp\Scheduling\Contracts\PatientVisits;
use OdontoApp\Scheduling\Domain\AgendaBlockRepository;
use OdontoApp\Scheduling\Domain\AgendaPreferencesRepository;
use OdontoApp\Scheduling\Domain\AgendaRepository;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Scheduling\Domain\ClinicHolidayRepository;
use OdontoApp\Scheduling\Domain\WaitlistRequestRepository;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAgendaBlockRepository;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAgendaNumbers;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAgendaPreferencesRepository;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAgendaRepository;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAppointmentRepository;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresClinicHolidayRepository;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresPatientAppointments;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresPatientVisits;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresWaitlistRequestRepository;

/** Wiring of the Scheduling module (ADR-0001 §8). */
final class SchedulingServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        AgendaRepository::class => PostgresAgendaRepository::class,
        AgendaBlockRepository::class => PostgresAgendaBlockRepository::class,
        AgendaPreferencesRepository::class => PostgresAgendaPreferencesRepository::class,
        AppointmentRepository::class => PostgresAppointmentRepository::class,
        ClinicHolidayRepository::class => PostgresClinicHolidayRepository::class,
        WaitlistRequestRepository::class => PostgresWaitlistRequestRepository::class,
        AgendaNumbers::class => PostgresAgendaNumbers::class,
        PatientVisits::class => PostgresPatientVisits::class,
        PatientAppointments::class => PostgresPatientAppointments::class,
    ];

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/../Interfaces/Http/routes.php');
        }
    }
}
