<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application\ListPatients;

use DateTimeImmutable;

/**
 * A patient in a list or in the autocomplete: never the full CPF (T-139).
 */
final readonly class PatientSummary
{
    public function __construct(
        public string $patientId,
        public string $name,
        public ?string $maskedCpf,
        public ?string $mobile,
        public ?string $birthDate,
        public ?int $age,
        public DateTimeImmutable $registeredAt,
    ) {}
}
