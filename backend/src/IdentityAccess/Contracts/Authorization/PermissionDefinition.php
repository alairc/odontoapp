<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Authorization;

/**
 * A permission as the owner module declares it (ADR-0015 §1): the key, the
 * area's name and what it allows, in pt-BR, for the user screen (RN-IAM-029).
 */
final readonly class PermissionDefinition
{
    public Permission $permission;

    public function __construct(
        string $key,
        public string $areaLabel,
        public string $description,
    ) {
        $this->permission = new Permission($key);
    }
}
