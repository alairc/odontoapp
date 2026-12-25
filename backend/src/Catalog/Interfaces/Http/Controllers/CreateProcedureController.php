<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Catalog\Application\Procedures\CreateProcedure;
use OdontoApp\Catalog\Interfaces\Http\Requests\ProcedureRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;

/** POST /api/v1/procedures: creates a procedure (RN-CAT-002). */
final readonly class CreateProcedureController
{
    public function __construct(
        private CreateProcedure $createProcedure,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ProcedureRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->createProcedure->handle($this->actor->get(), $request->procedure())], 201);
    }
}
