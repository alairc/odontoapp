<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Export;

use OdontoApp\Shared\Domain\Document\DocumentText;

/**
 * The CSV of a report as the Brazilian Excel opens it (RN-REL-012): UTF-8 with
 * BOM, ";" between cells, "dd/mm/aaaa" and "1234,56". A text a spreadsheet
 * would run as a formula gets an apostrophe before it (CA-REL-008).
 */
final class ReportCsv
{
    private const string BOM = "\u{FEFF}";

    public static function of(ReportTable $table): string
    {
        $header = array_map(static fn (ReportColumn $column): string => $column->label, $table->columns);

        if ($table->detailLabel !== null) {
            $header[] = $table->detailLabel;
        }

        $csv = self::BOM.self::line(array_map(self::text(...), $header));

        foreach ($table->lines as $line) {
            $cells = [];

            foreach ($table->columns as $index => $column) {
                $cells[] = self::cell($column->kind, $line->cells[$index]);
            }

            if ($table->detailLabel !== null) {
                $cells[] = self::text($line->detail ?? '');
            }

            $csv .= self::line($cells);
        }

        return $csv;
    }

    private static function cell(ColumnKind $kind, string|int|null $value): string
    {
        if ($value === null) {
            return '';
        }

        return match ($kind) {
            ColumnKind::Text, ColumnKind::Code => self::text((string) $value),
            ColumnKind::Date => DocumentText::date((string) $value),
            ColumnKind::Money => self::money((int) $value),
            ColumnKind::Number => (string) $value,
        };
    }

    /** "1234,56", without the thousands separator nor the currency, which would make it a text. */
    private static function money(int $cents): string
    {
        return ($cents < 0 ? '-' : '').intdiv(abs($cents), 100).','.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Spaces before the sign do not stop a spreadsheet, nor do a tab or a line break. */
    private static function text(string $value): string
    {
        return preg_match('/^\s*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
    }

    /**
     * @param  list<string>  $cells
     */
    private static function line(array $cells): string
    {
        return implode(';', array_map(
            static fn (string $cell): string => preg_match('/[;"\r\n]/', $cell) === 1 ? '"'.str_replace('"', '""', $cell).'"' : $cell,
            $cells,
        ))."\r\n";
    }
}
