<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Reporting\Application\Financial\ExportOverdueReport;
use OdontoApp\Reporting\Interfaces\Http\ReportFileResponse;
use OdontoApp\Reporting\Interfaces\Http\Requests\OverdueExportRequest;

/** GET /api/v1/reports/overdue/export: the report as a PDF or a CSV (RN-REL-010). */
final readonly class ExportOverdueReportController
{
    public function __construct(
        private ExportOverdueReport $export,
        private CurrentActor $actor,
    ) {}

    public function __invoke(OverdueExportRequest $request): Response
    {
        return ReportFileResponse::of($this->export->handle($this->actor->get(), $request->filters(), $request->orientation()));
    }
}
