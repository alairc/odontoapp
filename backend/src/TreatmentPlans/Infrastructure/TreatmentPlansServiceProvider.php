<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OdontoApp\IdentityAccess\Contracts\Authorization\ResourceRules;
use OdontoApp\TreatmentPlans\Application\Authorization\ResponsibleRule;
use OdontoApp\TreatmentPlans\Application\Documents\Port\QuoteSheets;
use OdontoApp\TreatmentPlans\Contracts\PerformedItems;
use OdontoApp\TreatmentPlans\Contracts\PlanItemSearch;
use OdontoApp\TreatmentPlans\Contracts\PlanRefunds;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlanRepository;
use OdontoApp\TreatmentPlans\Infrastructure\Documents\BladeQuoteSheets;
use OdontoApp\TreatmentPlans\Infrastructure\Persistence\PostgresPerformedItems;
use OdontoApp\TreatmentPlans\Infrastructure\Persistence\PostgresPlanItemSearch;
use OdontoApp\TreatmentPlans\Infrastructure\Persistence\PostgresPlanRefunds;
use OdontoApp\TreatmentPlans\Infrastructure\Persistence\PostgresTreatmentPlanRepository;

/** Wiring of the TreatmentPlans module (ADR-0001 §8). */
final class TreatmentPlansServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        TreatmentPlanRepository::class => PostgresTreatmentPlanRepository::class,
        PerformedItems::class => PostgresPerformedItems::class,
        PlanItemSearch::class => PostgresPlanItemSearch::class,
        PlanRefunds::class => PostgresPlanRefunds::class,
        QuoteSheets::class => BladeQuoteSheets::class,
    ];

    public function boot(): void
    {
        $this->app->make(ResourceRules::class)->register(new ResponsibleRule);
        $this->loadViewsFrom(__DIR__.'/Documents/views', BladeQuoteSheets::VIEWS);

        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/../Interfaces/Http/routes.php');
        }
    }
}
