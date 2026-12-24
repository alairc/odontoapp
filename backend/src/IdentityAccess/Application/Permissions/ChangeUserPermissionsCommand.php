<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Permissions;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

final readonly class ChangeUserPermissionsCommand
{
    /**
     * @param  list<string>  $permissions  every key the user should hold after the change
     */
    public function __construct(
        public Actor $actor,
        public Uuid $userId,
        public array $permissions,
    ) {}
}
