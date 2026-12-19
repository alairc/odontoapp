<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application\GetPatient;

use OdontoApp\Patients\Domain\PatientRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The basic data of a patient of the clinic (RN-PAC-023). A patient of another
 * clinic is "not found" (ADR-0004).
 */
#[NoPermissionRequired(reason: 'Every member of the clinic sees its patients: the catalog has no key to read them (PRD-001 §2.3, T-144).')]
final readonly class GetPatient
{
    public function __construct(
        private PatientRepository $patients,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException PATIENT_NOT_FOUND
     */
    public function handle(Uuid $patientId): PatientView
    {
        return PatientView::of($this->patients->get($patientId), $this->clock->today());
    }
}
