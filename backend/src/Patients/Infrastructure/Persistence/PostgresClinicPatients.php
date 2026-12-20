<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** patients.patients under RLS: a patient of another clinic is never found (ADR-0004). */
final readonly class PostgresClinicPatients implements ClinicPatients
{
    public function __construct(private DatabaseManager $db) {}

    public function isActivePatient(Uuid $patientId): bool
    {
        return $this->db->connection()->table('patients.patients')
            ->where('patient_id', $patientId->value)
            ->whereNull('removed_at')
            ->exists();
    }
}
