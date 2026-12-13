<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

/**
 * Resolves the clinic of an invitation link without a logged-in user
 * (ADR-0004 §5): only the IDs come out; the invitation itself is then read
 * inside the clinic's tenant, under RLS.
 */
interface InvitationLocator
{
    public function locate(string $tokenHash): ?InvitationLocation;
}
