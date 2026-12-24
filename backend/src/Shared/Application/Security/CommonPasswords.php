<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Security;

use SensitiveParameter;

/** Passwords found in common leaked-password lists (RN-IAM-012, RN-BKO-005). */
interface CommonPasswords
{
    public function contains(#[SensitiveParameter] string $password): bool;
}
