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

    /**
     * Definitions another module declares as plain data in its Contracts (ADR-0001: a
     * Contracts layer uses no other module), such as Patients\Contracts\Permissions.
     *
     * @param  list<array{key: string, area: string, description: string}>  $definitions
     * @return list<self>
     */
    public static function fromModule(array $definitions): array
    {
        return array_map(static fn (array $definition): self => new self($definition['key'], $definition['area'], $definition['description']), $definitions);
    }
}
