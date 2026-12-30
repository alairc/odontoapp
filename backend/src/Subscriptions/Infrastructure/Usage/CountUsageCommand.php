<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Usage;

use Illuminate\Console\Command;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\CountUsage\CountAccountUsage;
use OdontoApp\Subscriptions\Infrastructure\Billing\AccountRoutine;

/** Counts the use of every account once a day, for the list of the backoffice (RN-BKO-021, D-095). */
final class CountUsageCommand extends Command
{
    /** @var string */
    protected $signature = 'subscriptions:count-usage';

    /** @var string */
    protected $description = 'Conta pacientes, agendamentos do mês e armazenamento de cada conta (RN-BKO-021)';

    public function handle(AccountRoutine $routine, ClinicAccounts $accounts, CountAccountUsage $count): int
    {
        $counted = 0;
        $failed = $routine->runAsApplication(
            static fn (): iterable => array_map(static fn (Uuid $id): string => $id->value, $accounts->ids()),
            static function (Uuid $clinicId) use ($count, &$counted): void {
                $count->handle($clinicId);
                $counted++;
            },
        );

        $this->info("subscriptions:count-usage: {$counted} conta(s) contada(s), {$failed} com erro.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
