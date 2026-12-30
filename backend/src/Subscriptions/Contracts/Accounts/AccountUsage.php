<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The use of the accounts, counted once a day (RN-BKO-021, D-095). Read through
 * a view that only the backoffice role may read (T-100).
 */
interface AccountUsage
{
    /**
     * @param  list<Uuid>  $clinicIds
     * @return array<string, AccountUsageRecord> by clinic_id; an account not counted yet is absent
     */
    public function of(array $clinicIds): array;
}
