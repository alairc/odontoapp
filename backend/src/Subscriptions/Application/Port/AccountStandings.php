<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\Port;

use OdontoApp\Subscriptions\Domain\Account\AccountStanding;

/** The standing of the clinic of the TenantContext, today in its time zone. */
interface AccountStandings
{
    public function current(): AccountStanding;
}
