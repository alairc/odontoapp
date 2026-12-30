<?php

declare(strict_types=1);

namespace OdontoApp\Notifications\Infrastructure;

use Illuminate\Support\ServiceProvider;
use OdontoApp\Notifications\Contracts\EmailNotices;
use OdontoApp\Notifications\Infrastructure\Delivery\PurgeNoticesCommand;
use OdontoApp\Notifications\Infrastructure\Persistence\PostgresEmailNotices;

/** Wiring of the Notifications module (ADR-0001 §8, ADR-0012). */
final class NotificationsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        EmailNotices::class => PostgresEmailNotices::class,
    ];

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([PurgeNoticesCommand::class]);
        }
    }
}
