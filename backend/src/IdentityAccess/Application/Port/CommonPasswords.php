<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use SensitiveParameter;

/** Passwords found in common leaked-password lists (RN-IAM-012). */
interface CommonPasswords
{
    public function contains(#[SensitiveParameter] string $password): bool;
}
