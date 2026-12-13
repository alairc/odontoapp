<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Application\Permissions\GetPermissionCatalog;
use OdontoApp\IdentityAccess\Application\Permissions\PermissionArea;

/** GET /api/v1/permissions: the catalog grouped by area, for the user screen (RN-IAM-029). */
final readonly class PermissionCatalogController
{
    public function __construct(private GetPermissionCatalog $getPermissionCatalog) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => array_map(static fn (PermissionArea $area): array => [
            'area' => $area->label,
            'permissions' => array_map(static fn ($definition): array => [
                'key' => $definition->permission->key,
                'description' => $definition->description,
            ], $area->permissions),
        ], $this->getPermissionCatalog->handle())], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
