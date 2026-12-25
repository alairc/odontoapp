<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Certificates;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The certificates of the current clinic (RN-PRO-043). Removed drafts are never found. */
interface CertificateRepository
{
    /**
     * @throws DomainException CERTIFICATE_NOT_FOUND (404), also for a removed draft
     */
    public function get(Uuid $id): Certificate;

    /**
     * @throws DomainException VERSION_CONFLICT when another write came first
     */
    public function save(Certificate $certificate): void;

    /**
     * The certificates of a patient that were not removed, newest attendance first.
     *
     * @return list<Certificate>
     */
    public function ofPatient(Uuid $patientId): array;
}
