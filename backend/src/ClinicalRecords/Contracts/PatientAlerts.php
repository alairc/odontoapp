<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Contracts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The anamnesis alerts other modules show (RN-PRO-011): the agenda puts them
 * on the appointment of the patient (D-076). They are health data: the caller
 * shows them only to a user with Permissions::CLINICAL_VIEW (D-081).
 */
interface PatientAlerts
{
    /**
     * The alerts of the current anamnesis of each given patient of the
     * current clinic. Patients with no anamnesis, or none to alert, are left
     * out.
     *
     * @param  list<Uuid>  $patientIds
     * @return array<string, list<string>> patient id => alerts
     */
    public function of(array $patientIds): array;
}
