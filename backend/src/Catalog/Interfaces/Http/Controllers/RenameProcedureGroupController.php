<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Catalog\Application\Groups\RenameProcedureGroup;
use OdontoApp\Catalog\Interfaces\Http\Requests\VersionedNameRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/procedure-groups/{group}: renames a procedure group (RN-CAT-001). */
final readonly class RenameProcedureGroupController
{
    public function __construct(
        private RenameProcedureGroup $renameGroup,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionedNameRequest $request, string $group): JsonResponse
    {
        return new JsonResponse(['data' => $this->renameGroup->handle($this->actor->get(), new Uuid($group), $request->version(), $request->name())]);
    }
}
