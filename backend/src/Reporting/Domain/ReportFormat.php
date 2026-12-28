<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Domain;

/**
 * How a report is generated, as the audit names it (RN-REL-010, RN-REL-025):
 * on screen, by pages, or whole, up to a number of lines. Printing uses the
 * same PDF, told apart only in the audit.
 */
enum ReportFormat: string
{
    case Screen = 'screen';
    case Pdf = 'pdf';
    case Print = 'print';
    case Csv = 'csv';

    /** The lines read at once: a page of the screen, or the most the file holds. */
    public function maxLines(): int
    {
        return match ($this) {
            self::Screen => 50,
            self::Pdf, self::Print => 1_000,
            self::Csv => 10_000,
        };
    }
}
