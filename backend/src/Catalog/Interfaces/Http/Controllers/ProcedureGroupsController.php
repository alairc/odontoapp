<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Catalog\Application\Groups\ListProcedureGroups;

/** GET /api/v1/procedure-groups: the procedure groups of the clinic (RN-CAT-001). */
final readonly class ProcedureGroupsController
{
    public function __construct(private ListProcedureGroups $listGroups) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->listGroups->handle()]);
    }
}
