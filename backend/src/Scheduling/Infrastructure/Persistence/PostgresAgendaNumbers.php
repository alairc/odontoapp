<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Scheduling\Contracts\AgendaNumbers;
use OdontoApp\Scheduling\Contracts\PatientVisits;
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

    public function __construct(private DatabaseManager $db, private ClinicPatients $patients, private PatientVisits $visits) {}

    public function ofDay(DateTimeImmutable $day, ?Uuid $professionalId = null): array
    {
        $query = $this->startingBetween($day, $day->modify('+1 day'));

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

    public function ofMonth(DateTimeImmutable $day): int
    {
        $first = $day->modify('first day of this month');
        /** @var array<string, int> $byPatient */
        $byPatient = $this->startingBetween($first, $first->modify('+1 month'))
            ->groupBy('patient_id')
            ->selectRaw('patient_id, count(*) AS appointments')
            ->pluck('appointments', 'patient_id')
            ->all();

        return array_sum(array_intersect_key($byPatient, $this->active(array_keys($byPatient))));
    }

    public function patientsToReturn(DateTimeImmutable $lastSeenUntil, DateTimeImmutable $now, ?Uuid $professionalId = null): int
    {
        return count($this->visits->toReturn($lastSeenUntil, $now, $professionalId));
    }

    /** With a patient and not cancelled; the end is left out. */
    private function startingBetween(DateTimeImmutable $from, DateTimeImmutable $until): Builder
    {
        return $this->db->connection()->table(PostgresAppointmentRepository::TABLE)
            ->whereNotNull('patient_id')
            ->where('status', '<>', AppointmentStatus::Cancelled->value)
            ->where('starts_at', '>=', Timestamp::of($from))
            ->where('starts_at', '<', Timestamp::of($until));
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
