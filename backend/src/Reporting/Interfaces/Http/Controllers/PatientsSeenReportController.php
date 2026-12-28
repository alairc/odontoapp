<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Reporting\Application\Patients\ReportPatientsSeen;
use OdontoApp\Reporting\Interfaces\Http\Requests\PatientReportRequest;

/** GET /api/v1/reports/patients-seen: the patients attended in the period (RN-REL-023). */
final readonly class PatientsSeenReportController
{
    public function __construct(
        private ReportPatientsSeen $report,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PatientReportRequest $request): JsonResponse
    {
        return new JsonResponse($this->report->handle($this->actor->get(), $request->filters()));
    }
}
