<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts;

/** The plans anyone may see on the site (RN-ASS-003): active and visible, cheapest first. */
interface SitePlans
{
    /** @return list<SitePlan> */
    public function all(): array;
}
