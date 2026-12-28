<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Queue\Failed\DatabaseUuidFailedJobProvider;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\ServiceProvider;
use OdontoApp\Shared\Application\Audit\AuditReader;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Documents\DocumentRenderer;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Security\CommonPasswords;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Application\Storage\SignedLinks;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Tenancy\TenantSession;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Infrastructure\Audit\DatabaseAuditReader;
use OdontoApp\Shared\Infrastructure\Audit\DatabaseAuditTrail;
use OdontoApp\Shared\Infrastructure\Context\CorrelationId;
use OdontoApp\Shared\Infrastructure\Documents\GotenbergDocumentRenderer;
use OdontoApp\Shared\Infrastructure\Messaging\EventSubscriptions;
use OdontoApp\Shared\Infrastructure\Messaging\InboxGuard;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxEventPublisher;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use OdontoApp\Shared\Infrastructure\Messaging\RelayOutboxCommand;
use OdontoApp\Shared\Infrastructure\Persistence\DatabaseTransactionManager;
use OdontoApp\Shared\Infrastructure\Persistence\PostgresTenantSession;
use OdontoApp\Shared\Infrastructure\Queue\FailedJobStore;
use OdontoApp\Shared\Infrastructure\Security\FileCommonPasswords;
use OdontoApp\Shared\Infrastructure\Storage\S3FileStorage;
use OdontoApp\Shared\Infrastructure\Time\TenantClock;

/**
 * Wires the shared kernel's ports to their adapters (ADR-0001 §6). Loaded from
 * config/modules.php by the ModulesServiceProvider.
 */
final class SharedServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        TenantSession::class => PostgresTenantSession::class,
        TenantContext::class => TenantContext::class,
        Clock::class => TenantClock::class,
        TransactionManager::class => DatabaseTransactionManager::class,
        EventPublisher::class => OutboxEventPublisher::class,
        AuditTrail::class => DatabaseAuditTrail::class,
        AuditReader::class => DatabaseAuditReader::class,
        EventSubscriptions::class => EventSubscriptions::class,
        CorrelationId::class => CorrelationId::class,
        InboxGuard::class => InboxGuard::class,
        OutboxRelay::class => OutboxRelay::class,
        // The list is read once per process (RN-IAM-012, RN-BKO-005).
        CommonPasswords::class => FileCommonPasswords::class,
        FileStorage::class => S3FileStorage::class,
    ];

    public function register(): void
    {
        // PDF by the Gotenberg of the Compose (ADR-0008 §2).
        $this->app->singleton(DocumentRenderer::class, static fn (Application $app): DocumentRenderer => new GotenbergDocumentRenderer(
            $app->make(HttpFactory::class),
            (string) $app->make('config')->get('documents.gotenberg.url'),
            (int) $app->make('config')->get('documents.gotenberg.timeout_seconds'),
        ));

        // Links signed with a key derived from APP_KEY, apart from any other use of it (ADR-0017 §2).
        $this->app->singleton(SignedLinks::class, static fn (Application $app): SignedLinks => new SignedLinks(
            hash_hmac('sha256', 'odontoapp/file-links', (string) $app->make('config')->get('app.key'), true),
            $app->make(Clock::class),
        ));

        // shared.failed_jobs has no "id" column (ADR-0001 §4): same failer, ordered by failure time.
        $this->app->extend('queue.failer', static function (mixed $failer, Application $app): mixed {
            if (! $failer instanceof DatabaseUuidFailedJobProvider) {
                return $failer;
            }

            return new FailedJobStore(
                $app->make('db'),
                (string) $app->make('config')->get('queue.failed.database'),
                (string) $app->make('config')->get('queue.failed.table'),
            );
        });
    }

    public function boot(): void
    {
        // The layout the documents of the modules share (ADR-0008 §3).
        $this->loadViewsFrom(__DIR__.'/Documents/views', 'documents');

        // A worker leaves the previous job's clinic before taking the next one (ADR-0004 §3).
        $this->app->make(QueueManager::class)->looping(function (): void {
            $this->app->make(TenantContext::class)->leave();
        });

        // app.clinic_id lives in the database session: write it again when the
        // application connection opens late or reconnects mid-request.
        $this->app->make('events')->listen(ConnectionEstablished::class, function (ConnectionEstablished $event): void {
            if ($event->connectionName === $this->app->make('db')->getDefaultConnection()) {
                $this->app->make(TenantContext::class)->reapply();
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([RelayOutboxCommand::class]);
        }
    }
}
