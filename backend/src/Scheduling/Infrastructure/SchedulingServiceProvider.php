<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OdontoApp\Scheduling\Domain\AgendaRepository;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAgendaRepository;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAppointmentRepository;

/** Wiring of the Scheduling module (ADR-0001 §8). */
final class SchedulingServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        AgendaRepository::class => PostgresAgendaRepository::class,
        AppointmentRepository::class => PostgresAppointmentRepository::class,
    ];

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/../Interfaces/Http/routes.php');
        }
    }
}
