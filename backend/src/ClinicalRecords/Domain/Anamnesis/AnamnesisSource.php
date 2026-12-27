<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Anamnesis;

/** Who filled a version of the anamnesis (RN-PRO-012): the clinic, or the patient by the link. */
enum AnamnesisSource: string
{
    case Clinic = 'clinic';
    case Patient = 'patient';
}
