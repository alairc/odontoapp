<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Reporting\Application\Financial\ViewOverdueReport;
use OdontoApp\Reporting\Interfaces\Http\Requests\OverdueReportRequest;

/** GET /api/v1/reports/overdue: who owes (RN-REL-020). */
final readonly class OverdueReportController
{
    public function __construct(
        private ViewOverdueReport $viewReport,
        private CurrentActor $actor,
    ) {}

    public function __invoke(OverdueReportRequest $request): JsonResponse
    {
        return new JsonResponse($this->viewReport->handle($this->actor->get(), $request->filters()));
    }
}
