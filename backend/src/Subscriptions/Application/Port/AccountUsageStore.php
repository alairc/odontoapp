<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\Port;

use OdontoApp\Subscriptions\Contracts\Accounts\AccountUsageRecord;

/** Where the last count of the current clinic stays. */
interface AccountUsageStore
{
    /** Takes the place of the count before it. */
    public function save(AccountUsageRecord $usage): void;
}
