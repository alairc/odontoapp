<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Patients;

use OdontoApp\Reporting\Domain\ReportFormat;

/**
 * The filters of the reports of patients as typed (RN-REL-021 to RN-REL-023);
 * each report reads its own.
 */
final readonly class PatientReportFilters
{
    public function __construct(
        public ?string $from = null,
        public ?string $to = null,
        public ?string $professionalId = null,
        public ?string $insurance = null,
        public ?int $months = null,
        public int $page = 1,
        public ?string $generation = null,
        public ReportFormat $format = ReportFormat::Screen,
    ) {}

    /** The same filters for a file, which has every line and no page. */
    public function exportedAs(ReportFormat $format): self
    {
        return new self($this->from, $this->to, $this->professionalId, $this->insurance, $this->months, format: $format);
    }
}
