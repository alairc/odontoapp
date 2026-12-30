<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http;

use Illuminate\Http\Response;
use OdontoApp\Reporting\Application\Export\ExportedReport;
use OdontoApp\Shared\Application\Documents\PrintedDocument;
use OdontoApp\Shared\Interfaces\Http\PdfResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** An exported report (RN-REL-010): the PDF opens in the browser, the CSV is downloaded, and neither is cached (RN-GER-009). */
final class ReportFileResponse
{
    public static function of(ExportedReport $report): Response
    {
        if (! $report->csv) {
            return PdfResponse::of(new PrintedDocument($report->bytes, $report->fileName));
        }

        return new Response($report->bytes, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Length' => (string) strlen($report->bytes),
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $report->fileName),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
