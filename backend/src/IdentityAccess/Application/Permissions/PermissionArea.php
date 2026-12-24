<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Permissions;

use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionDefinition;

/** One area of the catalog as the user screen groups it (RN-IAM-029). */
final readonly class PermissionArea
{
    /**
     * @param  list<PermissionDefinition>  $permissions
     */
    public function __construct(
        public string $label,
        public array $permissions,
    ) {}
}
