<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Reporting\Application\Patients\ReportBirthdays;
use OdontoApp\Reporting\Interfaces\Http\Requests\PatientReportRequest;

/** GET /api/v1/reports/birthdays: the birthdays of the period (RN-REL-021). */
final readonly class BirthdaysReportController
{
    public function __construct(
        private ReportBirthdays $report,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PatientReportRequest $request): JsonResponse
    {
        return new JsonResponse($this->report->handle($this->actor->get(), $request->filters()));
    }
}
