<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Requests;

use OdontoApp\Reporting\Application\Patients\PatientReportFilters;

/** The filters of the reports of patients and the file to make of them. */
final class PatientExportRequest extends PatientReportRequest
{
    use AsksForFile;

    public function filters(): PatientReportFilters
    {
        return parent::filters()->exportedAs($this->fileFormat());
    }
}
