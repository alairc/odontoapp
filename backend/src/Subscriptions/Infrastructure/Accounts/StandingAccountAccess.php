<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Accounts;

use OdontoApp\Subscriptions\Application\Port\AccountStandings;
use OdontoApp\Subscriptions\Contracts\Access\AccessSituation;
use OdontoApp\Subscriptions\Contracts\Access\AccountAccess;

/** AccountAccess for the other modules, from the standing of the clinic. */
final readonly class StandingAccountAccess implements AccountAccess
{
    public function __construct(private AccountStandings $standings) {}

    public function current(): AccessSituation
    {
        $standing = $this->standings->current();

        return new AccessSituation($standing->isDelinquent(), $standing->suspended, $standing->lastSuspendedAt);
    }
}
