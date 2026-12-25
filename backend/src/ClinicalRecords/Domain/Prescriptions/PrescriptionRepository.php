<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Prescriptions;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

interface PrescriptionRepository
{
    /**
     * A prescription of the current clinic that was not removed.
     *
     * @throws DomainException PRESCRIPTION_NOT_FOUND (404)
     */
    public function get(Uuid $id): Prescription;

    /**
     * @throws DomainException VERSION_CONFLICT (409) when it changed since it was read
     */
    public function save(Prescription $prescription): void;

    /**
     * The prescriptions of a patient that were not removed, newest first.
     *
     * @return list<Prescription>
     */
    public function ofPatient(Uuid $patientId): array;
}
