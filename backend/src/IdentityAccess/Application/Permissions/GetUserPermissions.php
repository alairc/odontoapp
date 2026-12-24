<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Permissions;

use OdontoApp\IdentityAccess\Application\Authorization\EffectivePermissions;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Permissions;
use OdontoApp\IdentityAccess\Domain\PermissionManagement;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The permissions of a user of the clinic, for the user screen (RN-IAM-029). */
#[RequiresPermission(Permissions::USERS_VIEW)]
final readonly class GetUserPermissions
{
    public function __construct(
        private Authorizer $authorizer,
        private UserRepository $users,
        private EffectivePermissions $permissions,
    ) {}

    /**
     * @throws DomainException FORBIDDEN or USER_NOT_FOUND (also for a user of another clinic)
     */
    public function handle(Actor $actor, Uuid $userId): UserPermissionsView
    {
        $this->authorizer->check($actor, Permissions::of(Permissions::USERS_VIEW));
        $user = $this->users->get($userId);
        $viewer = $this->users->get($actor->userId);

        return new UserPermissionsView(
            $user->id()->value,
            $user->isTitular(),
            $this->permissions->of($user->id(), $user->isTitular()),
            PermissionManagement::mayChangePermissions($viewer, $user),
            PermissionManagement::mayChangeKind($viewer, $user),
        );
    }
}
