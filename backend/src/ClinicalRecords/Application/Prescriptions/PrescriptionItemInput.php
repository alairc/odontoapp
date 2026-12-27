<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

/** An item of a prescription as the user typed it (RN-PRO-042). */
final readonly class PrescriptionItemInput
{
    public function __construct(
        public ?string $medication,
        public ?string $concentration,
        public ?string $presentation,
        public ?string $posology,
        public ?string $use,
    ) {}
}
