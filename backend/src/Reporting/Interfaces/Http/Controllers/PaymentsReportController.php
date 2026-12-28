<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Reporting\Application\Financial\ViewPaymentsReport;
use OdontoApp\Reporting\Interfaces\Http\Requests\PaymentsReportRequest;

/** GET /api/v1/reports/payments: what was received in a period (RN-REL-024). */
final readonly class PaymentsReportController
{
    public function __construct(
        private ViewPaymentsReport $viewReport,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PaymentsReportRequest $request): JsonResponse
    {
        return new JsonResponse($this->viewReport->handle($this->actor->get(), $request->filters()));
    }
}
