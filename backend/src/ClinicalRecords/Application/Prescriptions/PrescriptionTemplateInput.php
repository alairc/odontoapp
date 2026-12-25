<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

/** A prescription template as typed on screen, unchecked (RN-PRO-040). */
final readonly class PrescriptionTemplateInput
{
    public function __construct(
        public ?string $name,
        public ?string $use,
        public ?string $concentration,
        public ?string $presentation,
        public ?string $posology,
        public ?string $description,
    ) {}
}
