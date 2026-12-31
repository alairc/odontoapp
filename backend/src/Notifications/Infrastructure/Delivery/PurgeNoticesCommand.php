<?php

declare(strict_types=1);

namespace OdontoApp\Notifications\Infrastructure\Delivery;

use Illuminate\Console\Command;

/** Deletes the old records of notices, once a day (RN-NOT-005; 90 days without an account, RN-ASS-032). */
final class PurgeNoticesCommand extends Command
{
    /** @var string */
    protected $signature = 'notifications:purge';

    /** @var string */
    protected $description = 'Apaga os registros antigos de avisos por e-mail (180 dias; 90 nos avisos sem conta)';

    public function handle(EmailDispatcher $emails): int
    {
        $this->info("notifications:purge: {$emails->purge()} registro(s) apagado(s).");

        return self::SUCCESS;
    }
}
