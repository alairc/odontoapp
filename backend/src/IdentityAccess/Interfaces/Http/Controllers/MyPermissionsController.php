<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Application\Permissions\GetMyPermissions;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;

/** GET /api/v1/me/permissions: the keys the user holds, read on every request (RN-IAM-027, RN-IAM-029). */
final readonly class MyPermissionsController
{
    public function __construct(
        private GetMyPermissions $getMyPermissions,
        private CurrentActor $actor,
    ) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->getMyPermissions->handle($this->actor->get())], 200, ['Cache-Control' => 'no-store']);
    }
}
