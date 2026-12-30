<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;
use OdontoApp\Subscriptions\Contracts\Limits\ClinicLimits;
use OdontoApp\Subscriptions\Contracts\SitePlans;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlanRepository;
use OdontoApp\Subscriptions\Domain\Subscription\SubscriptionRepository;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountSubscriptions;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresSubscriptionPlans;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSubscriptionPlanRepository;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSubscriptionRepository;

/** Wiring of the Subscriptions module (ADR-0001 §8, ADR-0013). */
final class SubscriptionsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        SubscriptionPlanRepository::class => PostgresSubscriptionPlanRepository::class,
        SubscriptionRepository::class => PostgresSubscriptionRepository::class,
        SitePlans::class => PostgresSitePlans::class,
        ClinicLimits::class => PostgresClinicLimits::class,
    ];

    /** @var array<class-string, class-string> */
    public array $bindings = [
        // Not singletons: the use cases behind them take the operator of each request.
        SubscriptionPlans::class => PostgresSubscriptionPlans::class,
        AccountSubscriptions::class => PostgresAccountSubscriptions::class,
    ];

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/../Interfaces/Http/routes.php');
        }
    }
}
