<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ShowSitePlans;

use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Subscriptions\Application\RequestSignup\LegalTexts;
use OdontoApp\Subscriptions\Contracts\SitePlans;

/** The plans on the site, cheapest first (RN-ASS-003). */
#[NoPermissionRequired(reason: 'Public: the plans anyone sees on the site (RN-ASS-003).')]
final readonly class ShowSitePlans
{
    public function __construct(
        private SitePlans $plans,
        private LegalTexts $texts,
        private ?string $supportEmail,
    ) {}

    public function handle(): SitePlansView
    {
        return new SitePlansView($this->plans->all(), $this->texts->termsVersion, $this->texts->privacyVersion, $this->supportEmail);
    }
}
