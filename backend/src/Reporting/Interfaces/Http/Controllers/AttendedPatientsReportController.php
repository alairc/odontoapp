<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Reporting\Application\Patients\ReportAttendedPatients;
use OdontoApp\Reporting\Interfaces\Http\Requests\PatientReportRequest;

/** GET /api/v1/reports/attended-patients: the patients attended in the period (RN-REL-023). */
final readonly class AttendedPatientsReportController
{
    public function __construct(
        private ReportAttendedPatients $report,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PatientReportRequest $request): JsonResponse
    {
        return new JsonResponse($this->report->handle($this->actor->get(), $request->filters()));
    }
}
