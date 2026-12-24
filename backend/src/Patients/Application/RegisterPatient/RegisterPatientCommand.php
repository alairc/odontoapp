<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application\RegisterPatient;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Patients\Domain\ValueObject\PatientData;

/**
 * @phpstan-import-type PatientInput from PatientData
 */
final readonly class RegisterPatientCommand
{
    /**
     * @param  PatientInput  $data
     */
    public function __construct(
        public Actor $actor,
        public array $data,
    ) {}
}
