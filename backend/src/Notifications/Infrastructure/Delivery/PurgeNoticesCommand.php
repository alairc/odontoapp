<?php

declare(strict_types=1);

namespace OdontoApp\Notifications\Infrastructure\Delivery;

use Illuminate\Console\Command;

/** Deletes the records of notices older than 180 days, once a day (RN-NOT-005). */
final class PurgeNoticesCommand extends Command
{
    /** @var string */
    protected $signature = 'notifications:purge';

    /** @var string */
    protected $description = 'Apaga os registros de avisos por e-mail com mais de 180 dias';

    public function handle(EmailDispatcher $emails): int
    {
        $this->info("notifications:purge: {$emails->purge()} registro(s) apagado(s).");

        return self::SUCCESS;
    }
}
