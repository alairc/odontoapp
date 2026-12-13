<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use OdontoApp\IdentityAccess\Domain\ValueObject\PasswordHash;
use SensitiveParameter;

interface PasswordHasher
{
    public function hash(#[SensitiveParameter] string $password): PasswordHash;

    /**
     * Without a hash (unknown e-mail) it still spends the time of a real check
     * and answers false, so the answer time does not tell which e-mails exist.
     */
    public function verify(#[SensitiveParameter] string $password, ?PasswordHash $hash): bool;
}
