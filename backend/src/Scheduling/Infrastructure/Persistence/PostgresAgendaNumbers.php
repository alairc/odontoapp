<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Scheduling\Contracts\AgendaNumbers;
use OdontoApp\Scheduling\Domain\AppointmentStatus;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/**
 * scheduling.appointments under RLS (ADR-0004). Which patients were removed is
 * asked to Patients, by the ids found (rule 1).
 */
final readonly class PostgresAgendaNumbers implements AgendaNumbers
{
    /** Patients asked about at once, well under the bindings PostgreSQL takes. */
    private const int BATCH = 5000;

    private const string LAST_SEEN = <<<'SQL'
        SELECT last_seen.patient_id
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
        SQL;

    public function __construct(private DatabaseManager $db, private ClinicPatients $patients) {}

    public function ofDay(DateTimeImmutable $day, ?Uuid $professionalId = null): array
    {
        $query = $this->db->connection()->table(PostgresAppointmentRepository::TABLE)
            ->whereNotNull('patient_id')
            ->where('status', '<>', AppointmentStatus::Cancelled->value)
            ->where('starts_at', '>=', Timestamp::of($day))
            ->where('starts_at', '<', Timestamp::of($day->modify('+1 day')));

        if ($professionalId !== null) {
            $query->where('professional_id', $professionalId->value);
        }

        $rows = $query->orderBy('professional_id')->get(['professional_id', 'patient_id', 'status']);
        $active = $this->active($rows->map(static fn (stdClass $row): string => (string) $row->patient_id)->all());
        $days = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            if (! isset($active[(string) $row->patient_id])) {
                continue;
            }

            $id = (string) $row->professional_id;
            $days[$id] ??= ['professional_id' => $id, 'appointments' => 0, 'missed' => 0];
            $days[$id]['appointments']++;

            if ($row->status === AppointmentStatus::Missed->value) {
                $days[$id]['missed']++;
            }
        }

        return array_values($days);
    }

    public function patientsToReturn(DateTimeImmutable $lastSeenUntil, DateTimeImmutable $now, ?Uuid $professionalId = null): int
    {
        $rows = $this->db->connection()->select(self::LAST_SEEN, [
            Timestamp::of($lastSeenUntil->modify('+1 day')),
            $professionalId?->value,
            $professionalId?->value,
            Timestamp::of($now),
        ]);

        return count($this->active(array_map(static fn (stdClass $row): string => (string) $row->patient_id, $rows)));
    }

    /**
     * @param  array<int, string>  $patientIds
     * @return array<string, string> the ones not removed, by id
     */
    private function active(array $patientIds): array
    {
        $active = [];

        foreach (array_chunk(array_unique($patientIds), self::BATCH) as $batch) {
            $active += $this->patients->activeNames(array_map(static fn (string $id): Uuid => new Uuid($id), $batch));
        }

        return $active;
    }
}
