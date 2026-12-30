<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Export;

use OdontoApp\Shared\Application\Documents\Letterhead;

/** What the template of the PDF prints, every text ready (RN-REL-010). */
final readonly class ReportSheet
{
    /**
     * @param  array<string, string>  $filters
     * @param  list<array{label: string, numeric: bool, whole: bool}>  $columns
     * @param  list<array{cells: list<string>, detail: string|null, subtotal: string|null}>  $lines
     * @param  array<string, string>  $totals
     * @param  array<string, list<array{label: string, value: string}>>  $summaries
     */
    public function __construct(
        public Letterhead $letterhead,
        public string $title,
        public string $generatedBy,
        public string $generatedAt,
        public array $filters,
        public array $columns,
        public array $lines,
        public array $totals,
        public array $summaries,
        public ?string $note,
    ) {}
}
