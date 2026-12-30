<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

/** The revenue of the platform (RN-BKO-030). Read through views that only the backoffice role may read (T-100). */
interface PlatformRevenue
{
    /** Of the current month, in the calendar of Brasília (T-368). */
    public function ofCurrentMonth(): ExpectedRevenue;
}
