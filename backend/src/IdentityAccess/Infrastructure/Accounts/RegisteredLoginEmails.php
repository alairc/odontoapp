<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Accounts;

use OdontoApp\IdentityAccess\Application\Port\CredentialDirectory;
use OdontoApp\IdentityAccess\Contracts\Signup\LoginEmails;
use OdontoApp\Shared\Domain\ValueObject\Email;

final readonly class RegisteredLoginEmails implements LoginEmails
{
    public function __construct(private CredentialDirectory $credentials) {}

    public function inUse(Email $email): bool
    {
        return $this->credentials->emailInUse($email);
    }
}
