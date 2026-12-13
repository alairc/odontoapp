<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Captcha;

use OdontoApp\IdentityAccess\Application\Port\CaptchaChallenge;
use OdontoApp\IdentityAccess\Application\Port\CaptchaChallenges;

/** A new proof-of-work challenge for the login screen (RN-IAM-017, D-032). Public. */
final readonly class IssueCaptcha
{
    public function __construct(private CaptchaChallenges $captchas) {}

    public function handle(): CaptchaChallenge
    {
        return $this->captchas->issue();
    }
}
