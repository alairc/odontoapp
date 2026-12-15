<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\ListUsers;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** An invitation not yet accepted nor canceled; it may have expired. */
final readonly class PendingInvitationView
{
    public function __construct(
        public Uuid $invitationId,
        public string $name,
        public string $email,
        public string $kind,
        public DateTimeImmutable $issuedAt,
        public DateTimeImmutable $expiresAt,
    ) {}

    public function expired(DateTimeImmutable $now): bool
    {
        return $now >= $this->expiresAt;
    }
}
