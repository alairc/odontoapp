<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis;

use OdontoApp\ClinicalRecords\Contracts\PatientAlerts;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisRepository;

/** The alerts of the current anamnesis of each patient (RN-PRO-011, RN-PRO-012). */
final readonly class CurrentPatientAlerts implements PatientAlerts
{
    public function __construct(private AnamnesisRepository $anamneses) {}

    public function of(array $patientIds): array
    {
        $alerts = [];

        foreach ($this->anamneses->currentOf($patientIds) as $patientId => $anamnesis) {
            $list = $anamnesis->alerts();

            if ($list !== []) {
                $alerts[$patientId] = $list;
            }
        }

        return $alerts;
    }
}
