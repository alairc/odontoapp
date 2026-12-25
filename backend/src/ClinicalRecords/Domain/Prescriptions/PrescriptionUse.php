<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Prescriptions;

/** How a medicine is used (RN-PRO-040): the prescription prints each in its own section (RN-PRO-042). */
enum PrescriptionUse: string
{
    case Internal = 'internal';
    case External = 'external';
}
