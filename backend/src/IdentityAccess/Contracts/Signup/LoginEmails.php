<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Signup;

use OdontoApp\Shared\Domain\ValueObject\Email;

/** Whether an e-mail already logs in to a clinic (RN-IAM-011), for a sign-up of the site (RN-ASS-022). */
interface LoginEmails
{
    public function inUse(Email $email): bool;
}
