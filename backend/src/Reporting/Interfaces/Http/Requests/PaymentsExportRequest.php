<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Requests;

use OdontoApp\Reporting\Application\Financial\PaymentsFilters;

/** The filters of the report of payments and the file to make of them. */
final class PaymentsExportRequest extends PaymentsReportRequest
{
    use AsksForFile;

    public function filters(): PaymentsFilters
    {
        return parent::filters()->exportedAs($this->fileFormat());
    }
}
