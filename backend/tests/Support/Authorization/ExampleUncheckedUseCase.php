<?php

declare(strict_types=1);

namespace Tests\Support\Authorization;

use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Permissions;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;

/** Self-test of PermissionRouteProbe: declares users.view and never checks it (the fault S-08 catches). */
#[RequiresPermission(Permissions::USERS_VIEW)]
final readonly class ExampleUncheckedUseCase
{
    public function __construct(private Authorizer $authorizer) {}

    public function handle(): void {}
}
