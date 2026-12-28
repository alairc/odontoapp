<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Export;

/** A line of an exported report: a cell per column, and what the PDF prints under it. */
final readonly class ReportLine
{
    /**
     * @param  list<string|int|null>  $cells
     * @param  string|null  $detail  under the line in the PDF, the last column in the CSV
     * @param  string|null  $subtotal  closes a group of lines, only in the PDF
     */
    public function __construct(
        public array $cells,
        public ?string $detail = null,
        public ?string $subtotal = null,
    ) {}
}
