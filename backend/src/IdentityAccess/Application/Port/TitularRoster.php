<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use DateTimeImmutable;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMember;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The users of the current tenant as the backoffice handles them: without the
 * password, which odonto_backoffice cannot read (T-101). Not the User
 * aggregate, which carries the password hash.
 */
interface TitularRoster
{
    /**
     * @return list<AccountMember> the titular first, then by name
     */
    public function members(): array;

    /**
     * Moves the titularity in one statement each: the old titular first, then the new one
     * (one titular per account, RN-IAM-014).
     *
     * @throws DomainException VERSION_CONFLICT when either changed meanwhile
     */
    public function transfer(Uuid $from, Uuid $to, DateTimeImmutable $now): void;
}
