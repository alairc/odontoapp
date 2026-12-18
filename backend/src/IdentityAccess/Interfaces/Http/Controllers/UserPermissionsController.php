<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Application\Permissions\GetUserPermissions;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/users/{user}/permissions: what a user of the clinic holds, with users.view. */
final readonly class UserPermissionsController
{
    public function __construct(
        private GetUserPermissions $getUserPermissions,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $user): JsonResponse
    {
        $view = $this->getUserPermissions->handle($this->actor->get(), new Uuid($user));

        return new JsonResponse(['data' => [
            'user_id' => $view->userId,
            'titular' => $view->titular,
            'permissions' => $view->permissions,
            'may_change_permissions' => $view->mayChangePermissions,
            'may_change_kind' => $view->mayChangeKind,
        ]], 200, ['Cache-Control' => 'no-store']);
    }
}
