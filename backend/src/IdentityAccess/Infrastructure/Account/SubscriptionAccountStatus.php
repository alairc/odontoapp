<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Account;

use OdontoApp\IdentityAccess\Application\Port\AccountSituation;
use OdontoApp\IdentityAccess\Application\Port\AccountStatusReader;
use OdontoApp\IdentityAccess\Domain\AccountStatus;
use OdontoApp\Subscriptions\Contracts\Access\AccountAccess;

/** Asks Subscriptions each time: no copy to be late after a payment (ADR-0013 §4). */
final readonly class SubscriptionAccountStatus implements AccountStatusReader
{
    public function __construct(private AccountAccess $access) {}

    public function current(): AccountSituation
    {
        $access = $this->access->current();

        return new AccountSituation(match (true) {
            $access->suspended => AccountStatus::Suspended,
            $access->delinquent => AccountStatus::Delinquent,
            default => AccountStatus::Active,
        }, $access->lastSuspendedAt);
    }
}
