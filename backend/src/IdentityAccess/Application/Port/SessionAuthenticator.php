<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The browser session of the application (Sanctum SPA, ADR-0002 §1). Only
 * IdentityAccess logs a user in (rule 11, S-01).
 */
interface SessionAuthenticator
{
    /** Logs the user in on a new session ID (no session fixation). */
    public function start(Uuid $userId): void;

    /**
     * Keeps the current session valid after the user's password changed; the
     * other sessions of the user end on their next request (RN-IAM-018).
     */
    public function refresh(Uuid $userId): void;

    /** When the current session logged in; null without a session, or one that does not say. */
    public function startedAt(): ?DateTimeImmutable;

    /** Logs out and discards the session. Safe without a session. */
    public function end(): void;
}
