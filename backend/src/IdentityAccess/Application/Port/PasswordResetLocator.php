<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Finds a password reset link by the hash of its token, before the tenant is
 * known (ADR-0004 §5): only its ID and its clinic.
 */
interface PasswordResetLocator
{
    /** @return array{reset_id: Uuid, clinic_id: Uuid}|null */
    public function locate(string $tokenHash): ?array;
}
