<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Reporting\Application\Financial\ExportPaymentsReport;
use OdontoApp\Reporting\Interfaces\Http\ReportFileResponse;
use OdontoApp\Reporting\Interfaces\Http\Requests\PaymentsExportRequest;

/** GET /api/v1/reports/payments/export: the report as a PDF or a CSV (RN-REL-010). */
final readonly class ExportPaymentsReportController
{
    public function __construct(
        private ExportPaymentsReport $export,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PaymentsExportRequest $request): Response
    {
        return ReportFileResponse::of($this->export->handle($this->actor->get(), $request->filters(), $request->orientation()));
    }
}
