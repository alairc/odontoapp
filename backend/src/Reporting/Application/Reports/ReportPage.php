<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Reports;

use OdontoApp\Reporting\Domain\ReportFormat;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The lines asked of a report (RN-REL-010): a page of 50 on screen, with the
 * generation it belongs to, sent back when turning pages (RN-REL-025), or the
 * whole report for a file.
 *
 * @phpstan-type PageMeta array{page: int, per_page: int, pages: int, rows: int, generation_id: string}
 */
final readonly class ReportPage
{
    public function __construct(
        public int $number,
        public ?Uuid $generation,
        public ReportFormat $format = ReportFormat::Screen,
    ) {}

    public function limit(): int
    {
        return $this->format->maxLines();
    }

    public function offset(): int
    {
        return ($this->number - 1) * $this->limit();
    }

    /**
     * A file is whole or is not made: never cut without a word.
     *
     * @throws DomainException REPORT_TOO_LARGE
     */
    public function assertFits(int $lines): void
    {
        if ($this->format === ReportFormat::Screen || $lines <= $this->limit()) {
            return;
        }

        $count = static fn (int $value): string => number_format($value, 0, ',', '.');

        throw DomainException::businessRule('REPORT_TOO_LARGE', $this->format === ReportFormat::Csv
            ? "O relatório tem {$count($lines)} linhas, e o CSV vai até {$count($this->limit())}. Filtre mais."
            : "O relatório tem {$count($lines)} linhas, e o PDF vai até {$count($this->limit())}. Filtre mais ou baixe em CSV.");
    }

    /**
     * @return PageMeta
     */
    public function meta(int $rows, Uuid $generation): array
    {
        return [
            'page' => $this->number,
            'per_page' => $this->limit(),
            'pages' => (int) ceil($rows / $this->limit()),
            'rows' => $rows,
            'generation_id' => $generation->value,
        ];
    }
}
