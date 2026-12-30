<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Financial;

use OdontoApp\Reporting\Domain\ReportFormat;

/** The filters of the report of payments as typed (RN-REL-024), the page and the generation it belongs to. */
final readonly class PaymentsFilters
{
    public function __construct(
        public ?string $from = null,
        public ?string $to = null,
        public ?string $paymentMethod = null,
        public ?string $responsible = null,
        public int $page = 1,
        public ?string $generation = null,
        public ReportFormat $format = ReportFormat::Screen,
    ) {}

    /** The same filters for a file, which has every line and no page. */
    public function exportedAs(ReportFormat $format): self
    {
        return new self($this->from, $this->to, $this->paymentMethod, $this->responsible, format: $format);
    }
}
