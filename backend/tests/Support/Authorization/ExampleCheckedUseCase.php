<?php

declare(strict_types=1);

namespace Tests\Support\Authorization;

use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\IdentityAccess\Contracts\Permissions;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;

/** Self-test of PermissionRouteProbe: declares users.view and checks it. */
#[RequiresPermission(Permissions::USERS_VIEW)]
final readonly class ExampleCheckedUseCase
{
    public function __construct(private Authorizer $authorizer, private CurrentActor $actor) {}

    public function handle(): void
    {
        $this->authorizer->check($this->actor->get(), Permissions::of(Permissions::USERS_VIEW));
    }
}
