<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Signup;

use OdontoApp\Shared\Domain\Error\DomainException;

/** The captcha of the login for another public form (RN-ASS-023, D-032). */
interface HumanCheck
{
    /**
     * Accepts a solved challenge once.
     *
     * @throws DomainException CAPTCHA_REQUIRED or CAPTCHA_INVALID, on the field captcha
     */
    public function assertPassed(?string $challenge, ?string $solution): void;
}
