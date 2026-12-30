<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Patients\Domain\ValueObject\BirthDate;
use OdontoApp\Shared\Domain\ValueObject\Cpf;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use stdClass;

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

    public function activeNames(array $patientIds): array
    {
        if ($patientIds === []) {
            return [];
        }

        $names = [];

        foreach ($this->db->connection()->table('patients.patients')
            ->whereIn('patient_id', array_values(array_unique(array_map(static fn (Uuid $id): string => $id->value, $patientIds))))
            ->whereNull('removed_at')
            ->get(['patient_id', 'name']) as $row) {
            /** @var stdClass $row */
            $names[(string) $row->patient_id] = (string) $row->name;
        }

        return $names;
    }

    public function activeContacts(array $patientIds): array
    {
        if ($patientIds === []) {
            return [];
        }

        $contacts = [];

        foreach ($this->db->connection()->table('patients.patients')
            ->whereIn('patient_id', array_values(array_unique(array_map(static fn (Uuid $id): string => $id->value, $patientIds))))
            ->whereNull('removed_at')
            ->get(['patient_id', 'name', 'mobile', 'phone']) as $row) {
            /** @var stdClass $row */
            $phone = $row->mobile ?? $row->phone;
            $contacts[(string) $row->patient_id] = ['name' => (string) $row->name, 'phone' => $phone === null ? null : (string) $phone];
        }

        return $contacts;
    }

    public function activeReportContacts(array $patientIds): array
    {
        if ($patientIds === []) {
            return [];
        }

        $contacts = [];

        foreach ($this->db->connection()->table('patients.patients')
            ->whereIn('patient_id', array_values(array_unique(array_map(static fn (Uuid $id): string => $id->value, $patientIds))))
            ->whereNull('removed_at')
            ->get(['patient_id', 'name', 'cpf', 'mobile']) as $row) {
            /** @var stdClass $row */
            $contacts[(string) $row->patient_id] = [
                'name' => (string) $row->name,
                'masked_cpf' => $row->cpf === null ? null : (new Cpf((string) $row->cpf))->masked(),
                'mobile' => $row->mobile === null ? null : (string) $row->mobile,
            ];
        }

        return $contacts;
    }

    public function activeEmailContact(Uuid $patientId): ?array
    {
        $row = $this->db->connection()->table('patients.patients')
            ->where('patient_id', $patientId->value)
            ->whereNull('removed_at')
            ->first(['name', 'email']);

        if (! $row instanceof stdClass) {
            return null;
        }

        return ['name' => (string) $row->name, 'email' => $row->email === null ? null : (string) $row->email];
    }

    public function withNameContaining(string $text, int $limit): array
    {
        $contains = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text).'%';
        $names = [];

        foreach ($this->db->connection()->table('patients.patients')
            ->whereNull('removed_at')
            ->whereRaw('unaccent(lower(name)) LIKE unaccent(lower(?))', [$contains])
            ->orderBy('name')
            ->orderBy('patient_id')
            ->limit($limit)
            ->get(['patient_id', 'name']) as $row) {
            /** @var stdClass $row */
            $names[(string) $row->patient_id] = (string) $row->name;
        }

        return $names;
    }

    public function anyWithPriceTable(Uuid $tableId): bool
    {
        return $this->db->connection()->table('patients.patients')->where('price_table_id', $tableId->value)->exists();
    }

    public function receiptPayer(Uuid $patientId, DateTimeImmutable $today): ?array
    {
        $row = $this->db->connection()->table('patients.patients')
            ->where('patient_id', $patientId->value)
            ->whereNull('removed_at')
            ->first(['name', 'cpf', 'birth_date', 'guardian_name', 'guardian_cpf']);

        if (! $row instanceof stdClass) {
            return null;
        }

        $minor = $row->birth_date !== null && (new BirthDate((string) $row->birth_date, $today))->isMinorOn($today);

        return [
            'name' => (string) $row->name,
            'cpf' => $row->cpf === null ? null : (new Cpf((string) $row->cpf))->formatted(),
            'minor' => $minor,
            'guardian_name' => $minor && $row->guardian_name !== null ? (string) $row->guardian_name : null,
            'guardian_cpf' => $minor && $row->guardian_cpf !== null ? (new Cpf((string) $row->guardian_cpf))->formatted() : null,
        ];
    }
}
