<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Billing;

use Illuminate\Console\Command;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\IssueInvoices\IssueAccountInvoices;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountSubscriptions;
use Throwable;

/**
 * Issues the invoices of the day (RN-ASS-050). Every hour, because the day
 * starts at different times in the time zones of the clinics; running again
 * issues nothing (RN-ASS-056).
 *
 * It runs on the odonto_backoffice role, whose views already tell which
 * accounts there are, and each account is written inside its tenant under RLS.
 * So it needs neither odonto_system nor new grants for the application.
 * An account that fails does not stop the others.
 */
final class IssueInvoicesCommand extends Command
{
    /** The connection of odonto_backoffice (config/database.php). */
    private const string CONNECTION = 'pgsql_backoffice';

    /** @var string */
    protected $signature = 'subscriptions:issue-invoices';

    /** @var string */
    protected $description = 'Emite as faturas do dia das contas com plano (RN-ASS-050)';

    public function handle(DatabaseManager $db, IssueAccountInvoices $issue, Clock $clock): int
    {
        return $db->usingConnection(self::CONNECTION, function () use ($db, $issue, $clock): int {
            $issued = 0;
            $failed = 0;
            // One day ahead of UTC covers every time zone; the use case checks the day of the clinic.
            $accounts = $db->connection()->table(PostgresAccountSubscriptions::VIEW)
                ->where('next_cycle_on', '<=', $clock->now()->modify('+1 day')->format('Y-m-d'))
                ->orderBy('next_cycle_on')
                ->orderBy('clinic_id')
                ->pluck('clinic_id');

            foreach ($accounts as $clinicId) {
                try {
                    $issued += $issue->handle(new Uuid((string) $clinicId));
                } catch (Throwable $error) {
                    report($error);
                    $failed++;
                }
            }

            $this->info("subscriptions:issue-invoices: {$issued} fatura(s) emitida(s), {$failed} conta(s) com erro.");

            return $failed === 0 ? self::SUCCESS : self::FAILURE;
        });
    }
}
