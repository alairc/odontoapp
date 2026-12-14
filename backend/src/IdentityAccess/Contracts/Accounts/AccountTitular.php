<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Accounts;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The titular of an account and its number of users, for the list of the
 * backoffice (RN-BKO-021, RN-BKO-025). The state says what the operator can do:
 *
 * - active: the titular accepted; the titular can be changed;
 * - invited: the invitation of the titular is still valid;
 * - expired: the invitation passed its 72 hours; invite again;
 * - none: no titular and no pending invitation; invite.
 */
final readonly class AccountTitular
{
    public const string ACTIVE = 'active';

    public const string INVITED = 'invited';

    public const string EXPIRED = 'expired';

    public const string NONE = 'none';

    public function __construct(
        public Uuid $clinicId,
        public int $usersCount,
        public string $state,
        public ?string $name = null,
        public ?string $email = null,
        public ?DateTimeImmutable $invitationExpiresAt = null,
    ) {}
}
