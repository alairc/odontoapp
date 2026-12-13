<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Authorization;

use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The keys a user holds, in catalog order: every key for the titular (RN-IAM-014, RN-IAM-029). */
final readonly class EffectivePermissions
{
    public function __construct(
        private PermissionCatalog $catalog,
        private RequestGrants $grants,
    ) {}

    /**
     * @return list<string>
     */
    public function of(Uuid $userId, bool $titular): array
    {
        if ($titular) {
            return $this->catalog->keys();
        }

        $granted = $this->grants->of($userId);
        $keys = [];

        foreach ($this->catalog->all() as $definition) {
            if ($granted->has($definition->permission)) {
                $keys[] = $definition->permission->key;
            }
        }

        return $keys;
    }
}
