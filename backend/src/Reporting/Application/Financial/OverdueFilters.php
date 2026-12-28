<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Financial;

/** The filters of the overdue report as typed (RN-REL-020), the page and the generation it belongs to. */
final readonly class OverdueFilters
{
    public function __construct(
        public ?string $responsible = null,
        public ?string $priceTableId = null,
        public ?string $from = null,
        public ?string $to = null,
        public int $page = 1,
        public ?string $generation = null,
    ) {}
}
