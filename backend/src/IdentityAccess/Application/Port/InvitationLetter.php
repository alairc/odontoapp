<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use SensitiveParameter;

/** The e-mail of an invitation (RN-IAM-010). The token exists only here and in the link. */
final readonly class InvitationLetter
{
    public function __construct(
        public Uuid $invitationId,
        public string $email,
        public string $name,
        public string $clinicName,
        public bool $titular,
        #[SensitiveParameter] public string $token,
        public DateTimeImmutable $expiresAt,
    ) {}
}
