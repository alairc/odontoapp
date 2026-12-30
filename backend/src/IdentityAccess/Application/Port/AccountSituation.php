<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use DateTimeImmutable;
use OdontoApp\IdentityAccess\Domain\AccountStatus;

final readonly class AccountSituation
{
    /** @param  DateTimeImmutable|null  $lastSuspendedAt  the last suspension, even one already lifted */
    public function __construct(
        public AccountStatus $status,
        public ?DateTimeImmutable $lastSuspendedAt = null,
    ) {}

    /**
     * Suspending ends the sessions (RN-BKO-023), also of who made no request
     * until the account was reactivated. A session that does not say when it
     * started counts as an old one.
     */
    public function outlives(?DateTimeImmutable $sessionStartedAt): bool
    {
        return $this->lastSuspendedAt !== null && ($sessionStartedAt === null || $sessionStartedAt < $this->lastSuspendedAt);
    }
}
