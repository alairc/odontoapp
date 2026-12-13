<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Permissions;

final readonly class UserPermissionsView
{
    /**
     * @param  list<string>  $permissions  in catalog order
     */
    public function __construct(
        public string $userId,
        public bool $titular,
        public array $permissions,
    ) {}
}
