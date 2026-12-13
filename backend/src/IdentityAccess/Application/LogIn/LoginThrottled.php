<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\LogIn;

use RuntimeException;

/**
 * Too many failed logins for this e-mail + IP (RN-IAM-017). Not a business-rule
 * refusal: the edge answers 429 TOO_MANY_REQUESTS with Retry-After.
 */
final class LoginThrottled extends RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Too many failed logins.');
    }
}
