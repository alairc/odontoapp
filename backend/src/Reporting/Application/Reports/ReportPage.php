<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Reports;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A page of a report on screen: 50 lines (RN-REL-010), and the generation it
 * belongs to, sent back when turning pages (RN-REL-025).
 *
 * @phpstan-type PageMeta array{page: int, per_page: int, pages: int, rows: int, generation_id: string}
 */
final readonly class ReportPage
{
    public const int PER_PAGE = 50;

    public function __construct(
        public int $number,
        public ?Uuid $generation,
    ) {}

    public function offset(): int
    {
        return ($this->number - 1) * self::PER_PAGE;
    }

    /**
     * @return PageMeta
     */
    public function meta(int $rows, Uuid $generation): array
    {
        return [
            'page' => $this->number,
            'per_page' => self::PER_PAGE,
            'pages' => (int) ceil($rows / self::PER_PAGE),
            'rows' => $rows,
            'generation_id' => $generation->value,
        ];
    }
}
