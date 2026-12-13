<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Permissions;

use OdontoApp\IdentityAccess\Application\Authorization\EffectivePermissions;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;

/** The keys the logged-in user holds, for the screens to show or hide actions (RN-IAM-029). */
#[NoPermissionRequired(reason: 'The user reads their own permissions.')]
final readonly class GetMyPermissions
{
    public function __construct(private EffectivePermissions $permissions) {}

    /**
     * @return list<string>
     */
    public function handle(Actor $actor): array
    {
        return $this->permissions->of($actor->userId, $actor->titular);
    }
}
