<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use DateTimeImmutable;
use SensitiveParameter;

/** The e-mail with the password reset link (RN-IAM-035). The token exists only here and in the link. */
final readonly class PasswordResetLetter
{
    public function __construct(
        public string $email,
        public string $name,
        public string $clinicName,
        #[SensitiveParameter] public string $token,
        public DateTimeImmutable $expiresAt,
    ) {}
}
