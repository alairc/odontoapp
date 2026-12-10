<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Messaging;

use Illuminate\Console\Command;

/**
 * Runs the OutboxRelay until the outbox is empty. Scheduled every few seconds
 * (routes/console.php); safe to run in parallel thanks to SKIP LOCKED.
 */
final class RelayOutboxCommand extends Command
{
    /** @var string */
    protected $signature = 'outbox:relay {--batch=100 : Mensagens por transação}';

    /** @var string */
    protected $description = 'Envia para a fila os eventos de integração gravados no outbox';

    public function handle(OutboxRelay $relay): int
    {
        $batch = max(1, (int) $this->option('batch'));
        $total = 0;

        do {
            $published = $relay->relay($batch);
            $total += $published;
        } while ($published === $batch);

        $this->info("outbox:relay: {$total} mensagem(ns) publicada(s).");

        return self::SUCCESS;
    }
}
