<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Export;

/** A column of an exported report. */
final readonly class ReportColumn
{
    public function __construct(
        public string $label,
        public ColumnKind $kind = ColumnKind::Text,
    ) {}
}
