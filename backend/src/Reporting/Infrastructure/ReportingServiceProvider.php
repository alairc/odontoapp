<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OdontoApp\IdentityAccess\Contracts\Authorization\ResourceRules;
use OdontoApp\Reporting\Application\Authorization\OwnNumbersRule;
use OdontoApp\Reporting\Application\Export\Port\ReportSheets;
use OdontoApp\Reporting\Domain\SavedFilters\SavedFilterRepository;
use OdontoApp\Reporting\Infrastructure\Documents\BladeReportSheets;
use OdontoApp\Reporting\Infrastructure\Persistence\PostgresSavedFilterRepository;

/** Wiring of the Reporting module (ADR-0001 §8, ADR-0018). */
final class ReportingServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        ReportSheets::class => BladeReportSheets::class,
        SavedFilterRepository::class => PostgresSavedFilterRepository::class,
    ];

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Documents/views', BladeReportSheets::VIEWS);
        $this->app->make(ResourceRules::class)->register(new OwnNumbersRule);

        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/../Interfaces/Http/routes.php');
        }
    }
}
