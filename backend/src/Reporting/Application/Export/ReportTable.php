<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Export;

use OdontoApp\Reporting\Domain\ReportKey;

/** A whole report, before it becomes a PDF or a CSV (RN-REL-010). */
final readonly class ReportTable
{
    /**
     * @param  array<string, string>  $filters  label => what was asked
     * @param  list<ReportColumn>  $columns
     * @param  list<ReportLine>  $lines
     * @param  array<string, string>  $totals  label => value, of the whole report
     * @param  array<string, list<array{label: string, value: string}>>  $summaries  title => its lines
     * @param  string|null  $detailLabel  the column of the details in the CSV; null when the lines have none
     */
    public function __construct(
        public ReportKey $report,
        public array $filters,
        public array $columns,
        public array $lines,
        public array $totals,
        public array $summaries = [],
        public ?string $detailLabel = null,
        public ?string $note = null,
    ) {}
}
