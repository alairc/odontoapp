<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ShowSitePlans;

use OdontoApp\Subscriptions\Contracts\SitePlan;

/** What the site needs to offer a sign-up: the plans and the versions of the legal texts to accept. */
final readonly class SitePlansView
{
    /** @param  list<SitePlan>  $plans */
    public function __construct(
        public array $plans,
        public string $termsVersion,
        public string $privacyVersion,
    ) {}
}
