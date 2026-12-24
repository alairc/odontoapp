<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Permissions;

use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;

/**
 * The catalog grouped by area, in declaration order, for the user screen
 * ("marcar/desmarcar todas" per area, RN-IAM-029).
 */
#[NoPermissionRequired(reason: 'The catalog is the same for every account and holds no account data.')]
final readonly class GetPermissionCatalog
{
    public function __construct(private PermissionCatalog $catalog) {}

    /**
     * @return list<PermissionArea>
     */
    public function handle(): array
    {
        $areas = [];

        foreach ($this->catalog->all() as $definition) {
            $areas[$definition->areaLabel][] = $definition;
        }

        return array_map(
            static fn (string $label, array $permissions): PermissionArea => new PermissionArea($label, $permissions),
            array_keys($areas),
            array_values($areas),
        );
    }
}
