<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Catalog\Application\Procedures\ListProcedures;
use OdontoApp\Catalog\Interfaces\Http\Requests\ProcedureSearchRequest;

/** GET /api/v1/procedures?q=&group_id=&inactive=: the procedures of the clinic (RN-CAT-019). */
final readonly class ProceduresController
{
    public function __construct(private ListProcedures $listProcedures) {}

    public function __invoke(ProcedureSearchRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->listProcedures->handle($request->filter())]);
    }
}
