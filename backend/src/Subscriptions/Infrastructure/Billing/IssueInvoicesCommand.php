<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Billing;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\IssueInvoices\IssueAccountInvoices;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountSubscriptions;

/**
 * Issues the invoices of the day (RN-ASS-050). Every hour, because the day
 * starts at different times in the time zones of the clinics; running again
 * issues nothing (RN-ASS-056).
 */
final class IssueInvoicesCommand extends Command
{
    /** @var string */
    protected $signature = 'subscriptions:issue-invoices';

    /** @var string */
    protected $description = 'Emite as faturas do dia das contas com plano (RN-ASS-050)';

    public function handle(AccountRoutine $routine, IssueAccountInvoices $issue, Clock $clock): int
    {
        $issued = 0;
        // One day ahead of UTC covers every time zone; the use case checks the day of the clinic.
        $lastDay = $clock->now()->modify('+1 day')->format('Y-m-d');

        $failed = $routine->run(
            static fn (Connection $db): iterable => $db->table(PostgresAccountSubscriptions::VIEW)
                ->where('next_cycle_on', '<=', $lastDay)
                ->orderBy('next_cycle_on')
                ->orderBy('clinic_id')
                ->pluck('clinic_id')
                ->all(),
            static function (Uuid $clinicId) use ($issue, &$issued): void {
                $issued += $issue->handle($clinicId);
            },
        );

        $this->info("subscriptions:issue-invoices: {$issued} fatura(s) emitida(s), {$failed} conta(s) com erro.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
