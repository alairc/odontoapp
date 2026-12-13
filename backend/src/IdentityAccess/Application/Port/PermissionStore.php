<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The explicit grants of identity.user_permissions (ADR-0015 §3), in the tenant
 * of the request: a user of another clinic has none.
 */
interface PermissionStore
{
    /**
     * @return list<string> the keys granted to the user
     */
    public function grantedTo(Uuid $userId): array;

    /**
     * @param  list<string>  $keys  keys not granted yet
     * @param  Uuid|null  $grantedBy  null for the grants every new user receives (RN-IAM-021)
     */
    public function grant(Uuid $userId, array $keys, ?Uuid $grantedBy, DateTimeImmutable $at): void;

    /**
     * @param  list<string>  $keys
     */
    public function revoke(Uuid $userId, array $keys): void;
}
