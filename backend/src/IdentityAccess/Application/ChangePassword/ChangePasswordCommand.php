<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\ChangePassword;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use SensitiveParameter;

final readonly class ChangePasswordCommand
{
    public function __construct(
        /** The authenticated user: one changes only one's own password. */
        public Uuid $userId,
        #[SensitiveParameter] public string $currentPassword,
        #[SensitiveParameter] public string $password,
        #[SensitiveParameter] public string $passwordConfirmation,
    ) {}
}
