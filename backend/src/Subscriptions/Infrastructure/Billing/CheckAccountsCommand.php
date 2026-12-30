<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Billing;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\AccountStanding\CheckAccountStanding;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceStatus;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountInvoices;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountSubscriptions;

/**
 * Warns of the end of the trial, of the grace and of the block (RN-ASS-042,
 * RN-ASS-060, RN-ASS-061). Every hour, for the time zones of the clinics; each
 * notice goes out once. The access never waits for it (ADR-0013 §3).
 */
final class CheckAccountsCommand extends Command
{
    /** @var string */
    protected $signature = 'subscriptions:check-accounts';

    /** @var string */
    protected $description = 'Avisa o fim do teste, a carência e o bloqueio das contas (RN-ASS-042, 060 e 061)';

    public function handle(AccountRoutine $routine, CheckAccountStanding $check, Clock $clock): int
    {
        $checked = 0;
        // A day on each side of UTC covers every time zone; the use case checks the day of the clinic.
        $yesterday = $clock->now()->modify('-1 day')->format('Y-m-d');
        $tomorrow = $clock->now()->modify('+1 day')->format('Y-m-d');
        $lastTrialDay = $clock->now()->modify('+'.(TrialPeriod::FIRST_NOTICE + 1).' days')->format('Y-m-d');

        $failed = $routine->run(
            static fn (Connection $db): iterable => $db->table(PostgresAccountSubscriptions::VIEW)
                ->whereBetween('trial_ends_on', [$yesterday, $lastTrialDay])
                ->orWhereNotNull('delinquency_announced_on')
                ->orWhereIn('clinic_id', static fn (Builder $overdue) => $overdue->select('clinic_id')->from(PostgresAccountInvoices::VIEW)
                    ->where('status', InvoiceStatus::Open->value)
                    ->where('due_on', '<', $tomorrow))
                ->orderBy('clinic_id')
                ->pluck('clinic_id')
                ->all(),
            static function (Uuid $clinicId) use ($check, &$checked): void {
                $check->handle($clinicId);
                $checked++;
            },
        );

        $this->info("subscriptions:check-accounts: {$checked} conta(s) conferida(s), {$failed} com erro.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
