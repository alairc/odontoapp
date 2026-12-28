<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Reporting\Application\Patients\ReportPatientsToReturn;
use OdontoApp\Reporting\Interfaces\Http\Requests\PatientReportRequest;

/** GET /api/v1/reports/patients-to-return: the patients to call back (RN-REL-022). */
final readonly class PatientsToReturnReportController
{
    public function __construct(
        private ReportPatientsToReturn $report,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PatientReportRequest $request): JsonResponse
    {
        return new JsonResponse($this->report->handle($this->actor->get(), $request->filters()));
    }
}
