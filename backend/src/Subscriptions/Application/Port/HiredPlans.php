<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\Port;

/** The versions of the plan of the clinic of the TenantContext. */
interface HiredPlans
{
    public function version(int $number): HiredPlan;
}
