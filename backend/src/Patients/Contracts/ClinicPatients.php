<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Contracts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The patients of the current clinic, for other modules (rule 1, T-155): an
 * appointment needs an active patient of the clinic (RN-AGE-011), and the
 * agenda shows the patient's name (RN-AGE-044) but not a removed patient's
 * appointments (RN-AGE-043).
 */
interface ClinicPatients
{
    /** The patient belongs to the current clinic and was not removed (RN-PAC-030). */
    public function isActivePatient(Uuid $patientId): bool;

    /**
     * The names of the given patients that belong to the current clinic and
     * were not removed; the others are left out (RN-AGE-043).
     *
     * @param  list<Uuid>  $patientIds
     * @return array<string, string> patient id => name
     */
    public function activeNames(array $patientIds): array;
}
