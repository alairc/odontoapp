<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Finds a login across every clinic, before the tenant is known (ADR-0004 §5):
 * the login resolves the clinic from the e-mail, the session from the user ID.
 * Answers only the fields of StoredCredentials, never the rest of the user.
 */
interface CredentialDirectory
{
    public function findByEmail(Email $email): ?StoredCredentials;

    public function findByUserId(Uuid $userId): ?StoredCredentials;

    /** Whether the e-mail already logs in to any clinic (RN-IAM-011, D-027). */
    public function emailInUse(Email $email): bool;
}
