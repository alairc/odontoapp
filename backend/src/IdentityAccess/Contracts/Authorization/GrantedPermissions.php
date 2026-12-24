<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Authorization;

/** The permissions a user holds, as a ResourceRule sees them. */
final readonly class GrantedPermissions
{
    /** @var array<string, true> */
    private array $keys;

    /**
     * @param  list<string>  $keys
     */
    public function __construct(array $keys)
    {
        $this->keys = array_fill_keys($keys, true);
    }

    public function has(Permission $permission): bool
    {
        return isset($this->keys[$permission->key]);
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->keys);
    }
}
