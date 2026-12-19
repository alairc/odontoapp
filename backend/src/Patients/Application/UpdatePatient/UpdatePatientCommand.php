<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application\UpdatePatient;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Patients\Domain\ValueObject\PatientData;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The whole record of the patient as the form sends it, with the version the
 * user saw (409 when someone saved first).
 *
 * @phpstan-import-type PatientInput from PatientData
 */
final readonly class UpdatePatientCommand
{
    /**
     * @param  PatientInput  $data
     */
    public function __construct(
        public Actor $actor,
        public Uuid $patientId,
        public int $version,
        public array $data,
    ) {}
}
