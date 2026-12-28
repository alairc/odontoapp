<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Infrastructure\Documents;

use Illuminate\Contracts\View\Factory;
use OdontoApp\Reporting\Application\Export\Port\ReportSheets;
use OdontoApp\Reporting\Application\Export\ReportSheet;

/** The PDF of the reports as a Blade template of the module (ADR-0008 §3). */
final readonly class BladeReportSheets implements ReportSheets
{
    public const string VIEWS = 'reporting-documents';

    public function __construct(private Factory $views) {}

    public function report(ReportSheet $sheet): string
    {
        return $this->views->make(self::VIEWS.'::report', ['sheet' => $sheet])->render();
    }
}
