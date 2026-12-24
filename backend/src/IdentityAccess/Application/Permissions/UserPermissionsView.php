<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Permissions;

final readonly class UserPermissionsView
{
    /**
     * @param  list<string>  $permissions  in catalog order
     * @param  bool  $mayChangePermissions  whether the viewer may change them (RN-IAM-022, RN-IAM-023)
     * @param  bool  $mayChangeKind  whether the viewer may change the user's kind (RN-IAM-024)
     */
    public function __construct(
        public string $userId,
        public bool $titular,
        public array $permissions,
        public bool $mayChangePermissions,
        public bool $mayChangeKind,
    ) {}
}
