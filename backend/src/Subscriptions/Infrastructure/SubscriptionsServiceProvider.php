<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OdontoApp\Subscriptions\Application\Port\AccountStandings;
use OdontoApp\Subscriptions\Application\Port\BillingGateway;
use OdontoApp\Subscriptions\Application\Port\ClinicInvoices;
use OdontoApp\Subscriptions\Application\Port\InvoiceMailer;
use OdontoApp\Subscriptions\Application\ShowSubscriptionStatus\ShowSubscriptionStatus;
use OdontoApp\Subscriptions\Contracts\Access\AccountAccess;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituations;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanChanges;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;
use OdontoApp\Subscriptions\Contracts\Limits\ClinicLimits;
use OdontoApp\Subscriptions\Contracts\SitePlans;
use OdontoApp\Subscriptions\Domain\Account\SuspensionRepository;
use OdontoApp\Subscriptions\Domain\Billing\PaymentInstructionsRepository;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceRepository;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlanRepository;
use OdontoApp\Subscriptions\Domain\PlanChange\PlanChangeRequestRepository;
use OdontoApp\Subscriptions\Domain\Subscription\SubscriptionRepository;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountInvoices;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountSituations;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountSubscriptions;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresPlanChanges;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresSubscriptionPlans;
use OdontoApp\Subscriptions\Infrastructure\Accounts\StandingAccountAccess;
use OdontoApp\Subscriptions\Infrastructure\Billing\CheckAccountsCommand;
use OdontoApp\Subscriptions\Infrastructure\Billing\IssueInvoicesCommand;
use OdontoApp\Subscriptions\Infrastructure\Billing\ManualBillingGateway;
use OdontoApp\Subscriptions\Infrastructure\Billing\NoticeInvoiceMailer;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresAccountStandings;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresClinicInvoices;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresInvoiceRepository;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresPaymentInstructionsRepository;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresPlanChangeRequestRepository;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSubscriptionPlanRepository;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSubscriptionRepository;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSuspensionRepository;

/** Wiring of the Subscriptions module (ADR-0001 §8, ADR-0013). */
final class SubscriptionsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        SubscriptionPlanRepository::class => PostgresSubscriptionPlanRepository::class,
        SubscriptionRepository::class => PostgresSubscriptionRepository::class,
        SitePlans::class => PostgresSitePlans::class,
        ClinicLimits::class => PostgresClinicLimits::class,
        InvoiceRepository::class => PostgresInvoiceRepository::class,
        SuspensionRepository::class => PostgresSuspensionRepository::class,
        AccountStandings::class => PostgresAccountStandings::class,
        AccountAccess::class => StandingAccountAccess::class,
        PlanChangeRequestRepository::class => PostgresPlanChangeRequestRepository::class,
        PaymentInstructionsRepository::class => PostgresPaymentInstructionsRepository::class,
        ClinicInvoices::class => PostgresClinicInvoices::class,
        BillingGateway::class => ManualBillingGateway::class,
        InvoiceMailer::class => NoticeInvoiceMailer::class,
    ];

    /** @var array<class-string, class-string> */
    public array $bindings = [
        // Not singletons: the use cases behind them take the operator of each request.
        SubscriptionPlans::class => PostgresSubscriptionPlans::class,
        AccountSubscriptions::class => PostgresAccountSubscriptions::class,
        AccountInvoices::class => PostgresAccountInvoices::class,
        AccountSituations::class => PostgresAccountSituations::class,
        PlanChanges::class => PostgresPlanChanges::class,
    ];

    public function register(): void
    {
        $this->app->when(ShowSubscriptionStatus::class)->needs('$supportEmail')->giveConfig('platform.support_email');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([IssueInvoicesCommand::class, CheckAccountsCommand::class]);
        }

        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/../Interfaces/Http/routes.php');
        }
    }
}
