<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

/**
 * Issues and checks the login captcha (RN-IAM-017, D-032). A challenge is
 * signed by the server, expires, and is accepted once.
 */
interface CaptchaChallenges
{
    public function issue(): CaptchaChallenge;

    /** True only for an unexpired challenge of this server, solved, and never used before. */
    public function redeem(string $challenge, string $solution): bool;
}
