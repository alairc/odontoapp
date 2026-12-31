<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Signup;

use Illuminate\Console\Command;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Subscriptions\Application\ReviewSignups\ReviewSignups;

/** The daily routine of the sign-ups, on the odonto_backoffice role: the application of the site neither lists nor deletes them. */
final class ReviewSignupsCommand extends Command
{
    /** The connection of odonto_backoffice (config/database.php). */
    private const string CONNECTION = 'pgsql_backoffice';

    /** @var string */
    protected $signature = 'subscriptions:review-signups';

    /** @var string */
    protected $description = 'Expira, apaga e limpa os cadastros do site fora do prazo (RN-ASS-021, RN-ASS-032, RN-ASS-033)';

    public function handle(DatabaseManager $db, ReviewSignups $review): int
    {
        $done = $db->usingConnection(self::CONNECTION, static fn () => $review->handle());

        $this->info("subscriptions:review-signups: {$done->expired} expirado(s), {$done->deleted} sem confirmação apagado(s), {$done->erased} com os dados apagados.");

        return self::SUCCESS;
    }
}
