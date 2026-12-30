<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\RequestSignup;

use OdontoApp\Clinics\Contracts\Accounts\ContractorData;
use OdontoApp\Clinics\Contracts\Accounts\ProfileData;

/** A sign-up as typed on the site (RN-ASS-020, RN-ASS-026). */
final readonly class RequestSignupCommand
{
    /** @param  ProfileData  $profile  with an empty invoice e-mail, it is the one of the titular */
    public function __construct(
        public string $planId,
        public ContractorData $contractor,
        public ProfileData $profile,
        public string $titularName,
        public string $titularEmail,
        public string $titularMobile,
        public string $termsVersion,
        public string $privacyVersion,
        public ?string $captchaChallenge,
        public ?string $captchaSolution,
        public string $ip,
    ) {}
}
