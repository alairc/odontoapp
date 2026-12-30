<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Export\Port;

use OdontoApp\Reporting\Application\Export\ReportSheet;

/**
 * Builds the whole HTML of a report, CSS and images inline, for the
 * DocumentRenderer (ADR-0008 §3). Every text is escaped.
 */
interface ReportSheets
{
    public function report(ReportSheet $sheet): string;
}
