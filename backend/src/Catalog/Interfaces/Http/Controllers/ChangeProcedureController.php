<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Catalog\Application\Procedures\ChangeProcedure;
use OdontoApp\Catalog\Interfaces\Http\Requests\ProcedureChangeRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/procedures/{procedure}: changes a procedure, active or not (RN-CAT-002, RN-CAT-006). */
final readonly class ChangeProcedureController
{
    public function __construct(
        private ChangeProcedure $changeProcedure,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ProcedureChangeRequest $request, string $procedure): JsonResponse
    {
        return new JsonResponse(['data' => $this->changeProcedure->handle($this->actor->get(), new Uuid($procedure), $request->version(), $request->procedure())]);
    }
}
