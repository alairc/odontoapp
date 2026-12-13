<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Authorization;

use OdontoApp\IdentityAccess\Application\Port\PermissionStore;
use OdontoApp\IdentityAccess\Contracts\Authorization\GrantedPermissions;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The grants of each user, read from the database once per request and kept
 * only during it (RN-IAM-027, S-09). One shared instance, emptied at the start
 * of every API request and every queue job (reset()), so it holds in any
 * process that serves more than one. A change made in this request is
 * forgotten at once, so the next check reads it again.
 */
final class RequestGrants
{
    /** @var array<string, GrantedPermissions> */
    private array $byUser = [];

    public function __construct(private readonly PermissionStore $store) {}

    public function of(Uuid $userId): GrantedPermissions
    {
        return $this->byUser[$userId->value] ??= new GrantedPermissions($this->store->grantedTo($userId));
    }

    public function forget(Uuid $userId): void
    {
        unset($this->byUser[$userId->value]);
    }

    public function reset(): void
    {
        $this->byUser = [];
    }
}
