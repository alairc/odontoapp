<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionUse;
use OdontoApp\ClinicalRecords\Domain\ValueObject\PrescriptionText;

/** The fields of a prescription template, checked (RN-PRO-040). */
final readonly class PrescriptionTemplateFields
{
    public function __construct(
        public PrescriptionText $name,
        public PrescriptionUse $use,
        public ?PrescriptionText $concentration,
        public ?PrescriptionText $presentation,
        public ?PrescriptionText $posology,
        public ?PrescriptionText $description,
    ) {}
}
