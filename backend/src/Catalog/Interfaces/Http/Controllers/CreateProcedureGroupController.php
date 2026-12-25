<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Catalog\Application\Groups\CreateProcedureGroup;
use OdontoApp\Catalog\Interfaces\Http\Requests\NameRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;

/** POST /api/v1/procedure-groups: creates a procedure group (RN-CAT-001). */
final readonly class CreateProcedureGroupController
{
    public function __construct(
        private CreateProcedureGroup $createGroup,
        private CurrentActor $actor,
    ) {}

    public function __invoke(NameRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->createGroup->handle($this->actor->get(), $request->name())], 201);
    }
}
