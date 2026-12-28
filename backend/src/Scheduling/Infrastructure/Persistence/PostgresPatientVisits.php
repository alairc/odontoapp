<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Scheduling\Contracts\PatientVisits;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/**
 * scheduling.appointments under RLS (ADR-0004). Which patients were removed is
 * asked to Patients, by the ids found (rule 1).
 */
final readonly class PostgresPatientVisits implements PatientVisits
{
    /** Patients asked about at once, well under the bindings PostgreSQL takes. */
    private const int BATCH = 5000;

    private const string TO_RETURN = <<<'SQL'
        SELECT last_seen.patient_id, last_seen.professional_id, last_seen.starts_at AS last_attended_at
        FROM (
            SELECT DISTINCT ON (a.patient_id) a.patient_id, a.professional_id, a.starts_at
            FROM scheduling.appointments a
            WHERE a.patient_id IS NOT NULL AND a.status = 'attended'
            ORDER BY a.patient_id, a.starts_at DESC, a.appointment_id DESC
        ) last_seen
        WHERE last_seen.starts_at < CAST(? AS timestamptz)
            AND (CAST(? AS uuid) IS NULL OR last_seen.professional_id = CAST(? AS uuid))
            AND NOT EXISTS (
                SELECT 1 FROM scheduling.appointments n
                WHERE n.patient_id = last_seen.patient_id
                    AND n.starts_at >= CAST(? AS timestamptz)
                    AND n.status NOT IN ('cancelled', 'missed'))
        ORDER BY last_seen.starts_at DESC, last_seen.patient_id
        SQL;

    private const string ATTENDED = <<<'SQL'
        SELECT a.patient_id, a.professional_id, COUNT(*) AS appointments, MAX(a.starts_at) AS last_attended_at
        FROM scheduling.appointments a
        WHERE a.patient_id IS NOT NULL AND a.status = 'attended'
            AND a.starts_at >= CAST(? AS timestamptz) AND a.starts_at < CAST(? AS timestamptz)
            AND (CAST(? AS uuid) IS NULL OR a.professional_id = CAST(? AS uuid))
        GROUP BY a.patient_id, a.professional_id
        ORDER BY MAX(a.starts_at) DESC, a.patient_id, a.professional_id
        SQL;

    public function __construct(private DatabaseManager $db, private ClinicPatients $patients) {}

    public function toReturn(DateTimeImmutable $lastSeenUntil, DateTimeImmutable $now, ?Uuid $professionalId = null): array
    {
        return array_map(static fn (stdClass $row): array => [
            'patient_id' => (string) $row->patient_id,
            'professional_id' => (string) $row->professional_id,
            'last_attended_at' => Timestamp::parse((string) $row->last_attended_at),
        ], $this->ofActivePatients($this->db->connection()->select(self::TO_RETURN, [
            Timestamp::of($lastSeenUntil->modify('+1 day')),
            $professionalId?->value,
            $professionalId?->value,
            Timestamp::of($now),
        ])));
    }

    public function attended(DateTimeImmutable $from, DateTimeImmutable $to, ?Uuid $professionalId = null): array
    {
        return array_map(static fn (stdClass $row): array => [
            'patient_id' => (string) $row->patient_id,
            'professional_id' => (string) $row->professional_id,
            'appointments' => (int) $row->appointments,
            'last_attended_at' => Timestamp::parse((string) $row->last_attended_at),
        ], $this->ofActivePatients($this->db->connection()->select(self::ATTENDED, [
            Timestamp::of($from),
            Timestamp::of($to->modify('+1 day')),
            $professionalId?->value,
            $professionalId?->value,
        ])));
    }

    /**
     * @param  array<int, stdClass>  $rows
     * @return list<stdClass>
     */
    private function ofActivePatients(array $rows): array
    {
        $ids = array_unique(array_map(static fn (stdClass $row): string => (string) $row->patient_id, $rows));
        $active = [];

        foreach (array_chunk($ids, self::BATCH) as $batch) {
            $active += $this->patients->activeNames(array_map(static fn (string $id): Uuid => new Uuid($id), $batch));
        }

        return array_values(array_filter($rows, static fn (stdClass $row): bool => isset($active[(string) $row->patient_id])));
    }
}
