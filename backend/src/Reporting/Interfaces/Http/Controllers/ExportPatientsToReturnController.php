<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Reporting\Application\Patients\ExportPatientsToReturn;
use OdontoApp\Reporting\Interfaces\Http\ReportFileResponse;
use OdontoApp\Reporting\Interfaces\Http\Requests\PatientExportRequest;

/** GET /api/v1/reports/patients-to-return/export: the report as a PDF or a CSV (RN-REL-010). */
final readonly class ExportPatientsToReturnController
{
    public function __construct(
        private ExportPatientsToReturn $export,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PatientExportRequest $request): Response
    {
        return ReportFileResponse::of($this->export->handle($this->actor->get(), $request->filters(), $request->orientation()));
    }
}
