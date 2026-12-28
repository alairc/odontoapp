<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OdontoApp\Patients\Contracts\Events\V1\PatientRemoved;
use OdontoApp\Receivables\Application\Accounts\AccountsList;
use OdontoApp\Receivables\Application\Accounts\AmendPlanAccount;
use OdontoApp\Receivables\Application\Accounts\CancelPlanAccount;
use OdontoApp\Receivables\Application\Accounts\HideRemovedPatientAccounts;
use OdontoApp\Receivables\Application\Accounts\OpenPlanAccount;
use OdontoApp\Receivables\Application\Accounts\PlanAccountsReader;
use OdontoApp\Receivables\Application\Receipts\Port\ReceiptSheets;
use OdontoApp\Receivables\Application\Schedules\InstallmentScheduler;
use OdontoApp\Receivables\Contracts\FinancialNumbers;
use OdontoApp\Receivables\Contracts\InstallmentSchedules;
use OdontoApp\Receivables\Contracts\OverdueAccounts;
use OdontoApp\Receivables\Contracts\PlanAccounts;
use OdontoApp\Receivables\Contracts\ReceivedPayments;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Receivables\Infrastructure\Documents\BladeReceiptSheets;
use OdontoApp\Receivables\Infrastructure\Persistence\PostgresAccountsList;
use OdontoApp\Receivables\Infrastructure\Persistence\PostgresFinancialNumbers;
use OdontoApp\Receivables\Infrastructure\Persistence\PostgresOverdueAccounts;
use OdontoApp\Receivables\Infrastructure\Persistence\PostgresPlanAccountRepository;
use OdontoApp\Receivables\Infrastructure\Persistence\PostgresReceivedPayments;
use OdontoApp\Shared\Infrastructure\Messaging\EventSubscriptions;
use OdontoApp\TreatmentPlans\Contracts\Events\V1\TreatmentPlanAmended;
use OdontoApp\TreatmentPlans\Contracts\Events\V1\TreatmentPlanApproved;
use OdontoApp\TreatmentPlans\Contracts\Events\V1\TreatmentPlanCancelled;

/** Wiring of the Receivables module (ADR-0001 §8). */
final class ReceivablesServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        PlanAccountRepository::class => PostgresPlanAccountRepository::class,
        InstallmentSchedules::class => InstallmentScheduler::class,
        AccountsList::class => PostgresAccountsList::class,
        FinancialNumbers::class => PostgresFinancialNumbers::class,
        OverdueAccounts::class => PostgresOverdueAccounts::class,
        ReceivedPayments::class => PostgresReceivedPayments::class,
        PlanAccounts::class => PlanAccountsReader::class,
        ReceiptSheets::class => BladeReceiptSheets::class,
    ];

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Documents/views', BladeReceiptSheets::VIEWS);

        $subscriptions = $this->app->make(EventSubscriptions::class);
        $subscriptions->subscribe(TreatmentPlanApproved::name(), OpenPlanAccount::class);
        $subscriptions->subscribe(PatientRemoved::name(), HideRemovedPatientAccounts::class);
        $subscriptions->subscribe(TreatmentPlanCancelled::name(), CancelPlanAccount::class);
        $subscriptions->subscribe(TreatmentPlanAmended::name(), AmendPlanAccount::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/../Interfaces/Http/routes.php');
        }
    }
}
