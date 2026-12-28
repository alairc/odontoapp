<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Requests;

use OdontoApp\Reporting\Application\Financial\OverdueFilters;

/** The filters of the overdue report and the file to make of them. */
final class OverdueExportRequest extends OverdueReportRequest
{
    use AsksForFile;

    public function filters(): OverdueFilters
    {
        return parent::filters()->exportedAs($this->fileFormat());
    }
}
