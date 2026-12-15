<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\ListUsers;

use OdontoApp\IdentityAccess\Application\Port\MemberDirectory;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Permissions;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;

/** The users of the clinic and the invitations still open (users.view, RN-IAM-020). */
#[RequiresPermission(Permissions::USERS_VIEW)]
final readonly class ListUsers
{
    public function __construct(
        private Authorizer $authorizer,
        private MemberDirectory $directory,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException FORBIDDEN
     */
    public function handle(Actor $actor): UserList
    {
        $this->authorizer->check($actor, Permissions::of(Permissions::USERS_VIEW));

        return new UserList($this->directory->members(), $this->directory->pendingInvitations(), $this->clock->now());
    }
}
