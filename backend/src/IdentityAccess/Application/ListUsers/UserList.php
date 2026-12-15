<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\ListUsers;

use DateTimeImmutable;

final readonly class UserList
{
    /**
     * @param  list<MemberView>  $members
     * @param  list<PendingInvitationView>  $invitations
     */
    public function __construct(
        public array $members,
        public array $invitations,
        public DateTimeImmutable $now,
    ) {}
}
