<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Requests;

use OdontoApp\Reporting\Domain\ReportFormat;
use OdontoApp\Shared\Domain\Document\PageOrientation;

/** What the export of any report takes besides its filters (RN-REL-010): the file, required, and the PDF's orientation. */
trait AsksForFile
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'format' => ['required', 'string', 'in:pdf,print,csv'],
            'orientation' => ['nullable', 'string', 'in:portrait,landscape'],
        ];
    }

    public function orientation(): PageOrientation
    {
        return $this->enum('orientation', PageOrientation::class) ?? PageOrientation::Portrait;
    }

    private function fileFormat(): ReportFormat
    {
        return ReportFormat::from($this->string('format')->value());
    }
}
