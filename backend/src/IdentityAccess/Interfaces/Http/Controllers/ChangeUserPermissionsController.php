<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Application\Permissions\ChangeUserPermissions;
use OdontoApp\IdentityAccess\Application\Permissions\ChangeUserPermissionsCommand;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\IdentityAccess\Interfaces\Http\Requests\ChangeUserPermissionsRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/users/{user}/permissions: sets the keys of another user (204, RN-IAM-022, RN-IAM-023). */
final readonly class ChangeUserPermissionsController
{
    public function __construct(
        private ChangeUserPermissions $changeUserPermissions,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ChangeUserPermissionsRequest $request, string $user): Response
    {
        /** @var list<string> $permissions */
        $permissions = array_values(array_map('strval', (array) $request->input('permissions', [])));

        $this->changeUserPermissions->handle(new ChangeUserPermissionsCommand($this->actor->get(), new Uuid($user), $permissions));

        return new Response(status: 204);
    }
}
