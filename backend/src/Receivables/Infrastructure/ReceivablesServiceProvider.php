<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OdontoApp\Receivables\Application\Accounts\OpenPlanAccount;
use OdontoApp\Receivables\Application\Schedules\InstallmentScheduler;
use OdontoApp\Receivables\Contracts\InstallmentSchedules;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Receivables\Infrastructure\Persistence\PostgresPlanAccountRepository;
use OdontoApp\Shared\Infrastructure\Messaging\EventSubscriptions;
use OdontoApp\TreatmentPlans\Contracts\Events\V1\TreatmentPlanApproved;

/** Wiring of the Receivables module (ADR-0001 §8). */
final class ReceivablesServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        PlanAccountRepository::class => PostgresPlanAccountRepository::class,
        InstallmentSchedules::class => InstallmentScheduler::class,
    ];

    public function boot(): void
    {
        $this->app->make(EventSubscriptions::class)->subscribe(TreatmentPlanApproved::name(), OpenPlanAccount::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/../Interfaces/Http/routes.php');
        }
    }
}
