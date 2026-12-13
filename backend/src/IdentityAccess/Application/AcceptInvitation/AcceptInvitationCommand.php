<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\AcceptInvitation;

use SensitiveParameter;

final readonly class AcceptInvitationCommand
{
    public function __construct(
        #[SensitiveParameter] public string $token,
        #[SensitiveParameter] public string $password,
        #[SensitiveParameter] public string $passwordConfirmation,
    ) {}
}
