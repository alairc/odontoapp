<?php

declare(strict_types=1);

namespace OdontoApp\Notifications\Infrastructure\Delivery;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Scheduled every ten seconds (routes/console.php), on the notifications queue
 * so a slow mail server never holds the scheduler. Unique while it waits or runs, so a
 * stopped worker does not find a pile of them.
 */
final class SendDueEmails implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const string QUEUE = 'notifications';

    private const int BATCH = 50;

    /** Longer than the worker's timeout (60 s), so the lock never outlives a killed job for long. */
    public int $uniqueFor = 120;

    public function __construct()
    {
        $this->onQueue(self::QUEUE);
    }

    public function handle(EmailDispatcher $emails): void
    {
        $emails->sendDue(self::BATCH);
    }
}
