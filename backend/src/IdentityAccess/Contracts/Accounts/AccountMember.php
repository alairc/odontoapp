<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Accounts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A user of an account as the backoffice sees it, to choose the new titular
 * (RN-BKO-025): name, e-mail and kind. Never the password nor patient data.
 */
final readonly class AccountMember
{
    public function __construct(
        public Uuid $userId,
        public string $name,
        public string $email,
        public string $kind,
        public bool $isTitular,
    ) {}
}
