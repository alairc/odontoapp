<?php

declare(strict_types=1);

namespace Tests\Support\Subscriptions;

use Illuminate\Support\Facades\Artisan;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituationRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituations;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Backoffice\OnBackofficeRole;

/** The situation of the accounts of the tests, changed as an operator would. */
final class SituationInput
{
    /** Runs the routine; returns what it said. */
    public static function check(): string
    {
        Artisan::call('subscriptions:check-accounts');

        return trim(Artisan::output());
    }

    /**
     * @template T
     *
     * @param  callable(AccountSituations): T  $work
     * @return T
     */
    public static function manage(callable $work): mixed
    {
        return AsOperator::run(static fn (): mixed => OnBackofficeRole::run(static fn (): mixed => $work(app(AccountSituations::class))));
    }

    public static function suspend(Uuid $clinicId, string $reason = 'Pedido da clínica'): void
    {
        self::manage(static fn (AccountSituations $situations) => $situations->suspend($clinicId, $reason));
    }

    public static function reactivate(Uuid $clinicId, string $reason = 'Resolvido'): void
    {
        self::manage(static fn (AccountSituations $situations) => $situations->reactivate($clinicId, $reason));
    }

    public static function of(Uuid $clinicId): AccountSituationRecord
    {
        return self::manage(static fn (AccountSituations $situations): AccountSituationRecord => $situations->find($clinicId));
    }
}
