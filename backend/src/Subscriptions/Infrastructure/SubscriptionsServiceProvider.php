<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OdontoApp\Notifications\Contracts\PlatformEmailNotices;
use OdontoApp\Shared\Infrastructure\Mail\PlainTextMail;
use OdontoApp\Subscriptions\Application\Port\AccountStandings;
use OdontoApp\Subscriptions\Application\Port\AccountUsageStore;
use OdontoApp\Subscriptions\Application\Port\BillingGateway;
use OdontoApp\Subscriptions\Application\Port\ClinicInvoices;
use OdontoApp\Subscriptions\Application\Port\HiredPlans;
use OdontoApp\Subscriptions\Application\Port\InvoiceMailer;
use OdontoApp\Subscriptions\Application\Port\SignupMailer;
use OdontoApp\Subscriptions\Application\Port\TrialDocuments;
use OdontoApp\Subscriptions\Application\RequestSignup\LegalTexts;
use OdontoApp\Subscriptions\Application\ShowSitePlans\ShowSitePlans;
use OdontoApp\Subscriptions\Application\ShowSubscriptionStatus\ShowSubscriptionStatus;
use OdontoApp\Subscriptions\Contracts\Access\AccountAccess;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituations;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountUsage;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanChanges;
use OdontoApp\Subscriptions\Contracts\Accounts\PlatformRevenue;
use OdontoApp\Subscriptions\Contracts\Accounts\Signups;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;
use OdontoApp\Subscriptions\Contracts\Limits\ClinicLimits;
use OdontoApp\Subscriptions\Contracts\SitePlans;
use OdontoApp\Subscriptions\Domain\Account\SuspensionRepository;
use OdontoApp\Subscriptions\Domain\Billing\PaymentInstructionsRepository;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceRepository;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlanRepository;
use OdontoApp\Subscriptions\Domain\PlanChange\PlanChangeRequestRepository;
use OdontoApp\Subscriptions\Domain\Signup\SignupRepository;
use OdontoApp\Subscriptions\Domain\Subscription\SubscriptionRepository;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountInvoices;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountSituations;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountSubscriptions;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountUsage;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresPlanChanges;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresPlatformRevenue;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresSignups;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresSubscriptionPlans;
use OdontoApp\Subscriptions\Infrastructure\Accounts\StandingAccountAccess;
use OdontoApp\Subscriptions\Infrastructure\Billing\CheckAccountsCommand;
use OdontoApp\Subscriptions\Infrastructure\Billing\IssueInvoicesCommand;
use OdontoApp\Subscriptions\Infrastructure\Billing\ManualBillingGateway;
use OdontoApp\Subscriptions\Infrastructure\Billing\NoticeInvoiceMailer;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresAccountStandings;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresAccountUsageStore;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresClinicInvoices;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresHiredPlans;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresInvoiceRepository;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresPaymentInstructionsRepository;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresPlanChangeRequestRepository;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSignupRepository;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSubscriptionPlanRepository;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSubscriptionRepository;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSuspensionRepository;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresTrialDocuments;
use OdontoApp\Subscriptions\Infrastructure\Signup\ReviewSignupsCommand;
use OdontoApp\Subscriptions\Infrastructure\Signup\SiteSignupMailer;
use OdontoApp\Subscriptions\Infrastructure\Usage\CountUsageCommand;

/** Wiring of the Subscriptions module (ADR-0001 §8, ADR-0013). */
final class SubscriptionsServiceProvider extends ServiceProvider
{
    /** RN-ASS-023: tries by IP, the ones refused for a wrong field included. */
    private const int SIGNUPS_PER_HOUR = 20;

    /** E-mails with a new link, by request. */
    private const int LINKS_PER_HOUR = 5;

    /** @var array<class-string, class-string> */
    public array $singletons = [
        SubscriptionPlanRepository::class => PostgresSubscriptionPlanRepository::class,
        SubscriptionRepository::class => PostgresSubscriptionRepository::class,
        SitePlans::class => PostgresSitePlans::class,
        ClinicLimits::class => PostgresClinicLimits::class,
        InvoiceRepository::class => PostgresInvoiceRepository::class,
        SuspensionRepository::class => PostgresSuspensionRepository::class,
        HiredPlans::class => PostgresHiredPlans::class,
        AccountStandings::class => PostgresAccountStandings::class,
        AccountAccess::class => StandingAccountAccess::class,
        PlanChangeRequestRepository::class => PostgresPlanChangeRequestRepository::class,
        PaymentInstructionsRepository::class => PostgresPaymentInstructionsRepository::class,
        ClinicInvoices::class => PostgresClinicInvoices::class,
        BillingGateway::class => ManualBillingGateway::class,
        InvoiceMailer::class => NoticeInvoiceMailer::class,
        SignupRepository::class => PostgresSignupRepository::class,
        TrialDocuments::class => PostgresTrialDocuments::class,
        AccountUsageStore::class => PostgresAccountUsageStore::class,
        AccountUsage::class => PostgresAccountUsage::class,
    ];

    /** @var array<class-string, class-string> */
    public array $bindings = [
        // Not singletons: the use cases behind them take the operator of each request.
        SubscriptionPlans::class => PostgresSubscriptionPlans::class,
        AccountSubscriptions::class => PostgresAccountSubscriptions::class,
        AccountInvoices::class => PostgresAccountInvoices::class,
        Signups::class => PostgresSignups::class,
        AccountSituations::class => PostgresAccountSituations::class,
        PlanChanges::class => PostgresPlanChanges::class,
        PlatformRevenue::class => PostgresPlatformRevenue::class,
    ];

    public function register(): void
    {
        $this->app->bind(LegalTexts::class, static fn (Application $app): LegalTexts => new LegalTexts(
            (string) $app->make('config')->get('site.terms_version'),
            (string) $app->make('config')->get('site.privacy_version'),
        ));
        $this->app->bind(SignupMailer::class, static fn (Application $app): SiteSignupMailer => new SiteSignupMailer(
            $app->make(PlainTextMail::class),
            $app->make(PlatformEmailNotices::class),
            (string) $app->make('config')->get('site.url'),
        ));
        $this->app->when(ShowSubscriptionStatus::class)->needs('$supportEmail')->giveConfig('platform.support_email');
        $this->app->when(ShowSitePlans::class)->needs('$supportEmail')->giveConfig('platform.support_email');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([IssueInvoicesCommand::class, CheckAccountsCommand::class, ReviewSignupsCommand::class, CountUsageCommand::class]);
        }

        $ip = static fn (Request $request): string => (string) $request->ip();
        RateLimiter::for('site-read', static fn (Request $request): Limit => Limit::perMinute(60)->by($ip($request)));
        RateLimiter::for('site-link', static fn (Request $request): Limit => Limit::perMinute(20)->by($ip($request)));
        RateLimiter::for('site-signup', static fn (Request $request): Limit => Limit::perHour(self::SIGNUPS_PER_HOUR)->by($ip($request)));
        RateLimiter::for('site-resend', static fn (Request $request): array => [
            Limit::perHour(self::SIGNUPS_PER_HOUR)->by('ip:'.$ip($request)),
            Limit::perHour(self::LINKS_PER_HOUR)->by('signup:'.strtolower($request->string('signup_id')->toString())),
        ]);

        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/../Interfaces/Http/routes.php');
        }
    }
}
