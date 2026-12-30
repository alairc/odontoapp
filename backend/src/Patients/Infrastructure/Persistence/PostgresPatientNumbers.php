<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Patients\Contracts\PatientNumbers;

/** patients.patients under RLS (ADR-0004). */
final readonly class PostgresPatientNumbers implements PatientNumbers
{
    public function __construct(private DatabaseManager $db) {}

    public function active(): int
    {
        return $this->db->connection()->table('patients.patients')->whereNull('removed_at')->count();
    }
}
