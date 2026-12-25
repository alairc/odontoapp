<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OdontoApp\Catalog\Application\SeedDefaultCatalog;
use OdontoApp\Catalog\Domain\Groups\ProcedureGroupRepository;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
use OdontoApp\Catalog\Domain\Procedures\ProcedureRepository;
use OdontoApp\Catalog\Infrastructure\Persistence\PostgresPriceTableRepository;
use OdontoApp\Catalog\Infrastructure\Persistence\PostgresProcedureGroupRepository;
use OdontoApp\Catalog\Infrastructure\Persistence\PostgresProcedureRepository;
use OdontoApp\Clinics\Contracts\Events\V1\ClinicRegistered;
use OdontoApp\Shared\Infrastructure\Messaging\EventSubscriptions;

/** Wiring of the Catalog module (ADR-0001 §8). */
final class CatalogServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        PriceTableRepository::class => PostgresPriceTableRepository::class,
        ProcedureGroupRepository::class => PostgresProcedureGroupRepository::class,
        ProcedureRepository::class => PostgresProcedureRepository::class,
    ];

    public function boot(): void
    {
        $this->app->make(EventSubscriptions::class)->subscribe(ClinicRegistered::name(), SeedDefaultCatalog::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/../Interfaces/Http/routes.php');
        }
    }
}
