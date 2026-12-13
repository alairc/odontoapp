<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use OdontoApp\IdentityAccess\Domain\ValueObject\PasswordHash;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** What a login or a session needs before any tenant exists: who, which clinic, which hash. */
final readonly class StoredCredentials
{
    public function __construct(
        public Uuid $userId,
        public Uuid $clinicId,
        public PasswordHash $passwordHash,
    ) {}
}
