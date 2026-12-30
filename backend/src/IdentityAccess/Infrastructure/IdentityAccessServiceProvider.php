<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OdontoApp\Catalog\Contracts\Permissions as CatalogPermissions;
use OdontoApp\ClinicalRecords\Contracts\Permissions as ClinicalRecordsPermissions;
use OdontoApp\IdentityAccess\Application\Authorization\PermissionAuthorizer;
use OdontoApp\IdentityAccess\Application\Authorization\RequestGrants;
use OdontoApp\IdentityAccess\Application\Captcha\CaptchaGate;
use OdontoApp\IdentityAccess\Application\Port\AccountStatusReader;
use OdontoApp\IdentityAccess\Application\Port\CaptchaChallenges;
use OdontoApp\IdentityAccess\Application\Port\CredentialDirectory;
use OdontoApp\IdentityAccess\Application\Port\InvitationLocator;
use OdontoApp\IdentityAccess\Application\Port\InvitationMailer;
use OdontoApp\IdentityAccess\Application\Port\LoginThrottle;
use OdontoApp\IdentityAccess\Application\Port\MemberDirectory;
use OdontoApp\IdentityAccess\Application\Port\PasswordHasher;
use OdontoApp\IdentityAccess\Application\Port\PasswordResetLocator;
use OdontoApp\IdentityAccess\Application\Port\PasswordResetMailer;
use OdontoApp\IdentityAccess\Application\Port\PermissionStore;
use OdontoApp\IdentityAccess\Application\Port\SeatCounter;
use OdontoApp\IdentityAccess\Application\Port\SessionAuthenticator;
use OdontoApp\IdentityAccess\Application\Port\TitularChangeMailer;
use OdontoApp\IdentityAccess\Application\Port\TitularRoster;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMembers;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionDefinition;
use OdontoApp\IdentityAccess\Contracts\Authorization\ResourceRules;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicSeats;
use OdontoApp\IdentityAccess\Contracts\Permissions;
use OdontoApp\IdentityAccess\Contracts\Signup\HumanCheck;
use OdontoApp\IdentityAccess\Contracts\Signup\LoginEmails;
use OdontoApp\IdentityAccess\Domain\InvitationRepository;
use OdontoApp\IdentityAccess\Domain\PasswordResetRepository;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\IdentityAccess\Infrastructure\Account\AlwaysActiveAccountStatus;
use OdontoApp\IdentityAccess\Infrastructure\Accounts\PostgresAccountMembers;
use OdontoApp\IdentityAccess\Infrastructure\Accounts\RegisteredLoginEmails;
use OdontoApp\IdentityAccess\Infrastructure\Auth\AuthorizationScope;
use OdontoApp\IdentityAccess\Infrastructure\Auth\IdentityUserProvider;
use OdontoApp\IdentityAccess\Infrastructure\Auth\LaravelPasswordHasher;
use OdontoApp\IdentityAccess\Infrastructure\Auth\LaravelSessionAuthenticator;
use OdontoApp\IdentityAccess\Infrastructure\Auth\SessionCurrentActor;
use OdontoApp\IdentityAccess\Infrastructure\Mail\MailInvitationMailer;
use OdontoApp\IdentityAccess\Infrastructure\Mail\MailPasswordResetMailer;
use OdontoApp\IdentityAccess\Infrastructure\Mail\NoticeTitularChangeMailer;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresClinicProfessionals;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresCredentialDirectory;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresInvitationLocator;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresInvitationRepository;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresMemberDirectory;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresPasswordResetLocator;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresPasswordResetRepository;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresPermissionStore;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresSeats;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresTitularRoster;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresUserRepository;
use OdontoApp\IdentityAccess\Infrastructure\Security\CacheLoginThrottle;
use OdontoApp\IdentityAccess\Infrastructure\Security\HmacCaptchaChallenges;
use OdontoApp\IdentityAccess\Interfaces\Http\Middleware\StartAuthorizationScope;
use OdontoApp\Patients\Contracts\Permissions as PatientsPermissions;
use OdontoApp\Receivables\Contracts\Permissions as ReceivablesPermissions;
use OdontoApp\Reporting\Contracts\Permissions as ReportingPermissions;
use OdontoApp\Scheduling\Contracts\Permissions as SchedulingPermissions;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Infrastructure\Mail\PlainTextMail;
use OdontoApp\TreatmentPlans\Contracts\Permissions as TreatmentPlansPermissions;

/**
 * Wiring of the IdentityAccess module (ADR-0001 §8): ports, the "identity" user
 * provider of the session guard and the /api/v1 routes.
 */
final class IdentityAccessServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        UserRepository::class => PostgresUserRepository::class,
        InvitationRepository::class => PostgresInvitationRepository::class,
        CredentialDirectory::class => PostgresCredentialDirectory::class,
        InvitationLocator::class => PostgresInvitationLocator::class,
        PasswordHasher::class => LaravelPasswordHasher::class,
        LoginThrottle::class => CacheLoginThrottle::class,
        AccountStatusReader::class => AlwaysActiveAccountStatus::class,
        PermissionStore::class => PostgresPermissionStore::class,
        TitularRoster::class => PostgresTitularRoster::class,
        MemberDirectory::class => PostgresMemberDirectory::class,
        PasswordResetRepository::class => PostgresPasswordResetRepository::class,
        PasswordResetLocator::class => PostgresPasswordResetLocator::class,
        ClinicProfessionals::class => PostgresClinicProfessionals::class,
        ClinicSeats::class => PostgresSeats::class,
        SeatCounter::class => PostgresSeats::class,
        LoginEmails::class => RegisteredLoginEmails::class,
    ];

    /** @var array<class-string, class-string> */
    public array $bindings = [
        // Holds the guard and the session store of the current request: never cached.
        SessionAuthenticator::class => LaravelSessionAuthenticator::class,
        Authorizer::class => PermissionAuthorizer::class,
        // The use cases behind it take the operator of each request.
        AccountMembers::class => PostgresAccountMembers::class,
        HumanCheck::class => CaptchaGate::class,
        TitularChangeMailer::class => NoticeTitularChangeMailer::class,
    ];

    public function register(): void
    {
        // The central registry of permissions (ADR-0015 §1): the
        // keys each module declares, in the order of the user screen (T-079).
        $this->app->singleton(PermissionCatalog::class, static function (): PermissionCatalog {
            $catalog = new PermissionCatalog;
            $catalog->declare(...PermissionDefinition::fromModule(PatientsPermissions::definitions()), ...PermissionDefinition::fromModule(SchedulingPermissions::definitions()), ...PermissionDefinition::fromModule(ClinicalRecordsPermissions::definitions()), ...PermissionDefinition::fromModule(TreatmentPlansPermissions::definitions()), ...PermissionDefinition::fromModule(ReceivablesPermissions::definitions()), ...PermissionDefinition::fromModule(ReportingPermissions::definitions()), ...PermissionDefinition::fromModule(CatalogPermissions::definitions()), ...Permissions::definitions());

            return $catalog;
        });
        $this->app->singleton(ResourceRules::class);

        // Read once per request or job, never kept between them (RN-IAM-027): one
        // shared instance each, emptied by AuthorizationScope before every request and job.
        $this->app->singleton(RequestGrants::class);
        $this->app->singleton(SessionCurrentActor::class);
        $this->app->alias(SessionCurrentActor::class, CurrentActor::class);

        $this->app->bind(CaptchaChallenges::class, static function (Application $app): HmacCaptchaChallenges {
            $config = $app->make('config');

            return new HmacCaptchaChallenges(
                (string) $config->get('app.key'),
                (int) $config->get('identity.captcha.difficulty'),
                (int) $config->get('identity.captcha.ttl_seconds'),
                $app->make('cache.store'),
                $app->make(Clock::class),
            );
        });

        $this->app->bind(PasswordResetMailer::class, static fn (Application $app): MailPasswordResetMailer => new MailPasswordResetMailer(
            $app->make(PlainTextMail::class),
            (string) $app->make('config')->get('app.url'),
        ));

        $this->app->bind(InvitationMailer::class, static fn (Application $app): MailInvitationMailer => new MailInvitationMailer(
            $app->make(PlainTextMail::class),
            (string) $app->make('config')->get('app.url'),
        ));
    }

    public function boot(): void
    {
        $this->app->make(Router::class)->prependMiddlewareToGroup('api', StartAuthorizationScope::class);
        Queue::before(fn () => $this->app->make(AuthorizationScope::class)->start());

        Auth::provider('identity', static fn (Application $app): IdentityUserProvider => $app->make(IdentityUserProvider::class));

        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/../Interfaces/Http/routes.php');
        }
    }
}
