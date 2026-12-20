<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Contracts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The patients of the current clinic, for other modules (rule 1, T-155): an
 * appointment needs an active patient of the clinic (RN-AGE-011).
 */
interface ClinicPatients
{
    /** The patient belongs to the current clinic and was not removed (RN-PAC-030). */
    public function isActivePatient(Uuid $patientId): bool;
}
