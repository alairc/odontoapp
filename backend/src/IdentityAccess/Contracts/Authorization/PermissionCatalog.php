<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Authorization;

use InvalidArgumentException;

/**
 * The central registry of permissions (ADR-0015 §1): each module declares its
 * own in its service provider, in the order the user screen shows them. A key
 * is declared once. The screen groups by area name, which is not always the
 * key's prefix: reports.financial is shown under "Financeiro" (PRD-001 §2.3).
 */
final class PermissionCatalog
{
    /** @var array<string, PermissionDefinition> key => definition, in declaration order */
    private array $definitions = [];

    public function declare(PermissionDefinition ...$definitions): void
    {
        foreach ($definitions as $definition) {
            $key = $definition->permission->key;

            if (isset($this->definitions[$key])) {
                throw new InvalidArgumentException("Permission declared twice: {$key}");
            }

            $this->definitions[$key] = $definition;
        }
    }

    /**
     * @return list<PermissionDefinition>
     */
    public function all(): array
    {
        return array_values($this->definitions);
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->definitions);
    }

    public function has(Permission $permission): bool
    {
        return isset($this->definitions[$permission->key]);
    }

    /**
     * @throws InvalidArgumentException for a key outside the catalog (a programming error)
     */
    public function definition(Permission $permission): PermissionDefinition
    {
        return $this->definitions[$permission->key]
            ?? throw new InvalidArgumentException("Permission not in the catalog: {$permission->key}");
    }
}
