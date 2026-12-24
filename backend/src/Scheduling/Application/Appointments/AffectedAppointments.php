<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Scheduling\Domain\Appointment;

/**
 * Active appointments a change of the agenda left in the way, for the
 * reception to reschedule or keep: a one-off block over them (RN-AGE-023), a
 * new grid they no longer fit (RN-AGE-007, D-064) or a holiday that closes the
 * agenda (RN-AGE-040). Nothing is moved or cancelled by itself. Each one names
 * its professional and its patient (T-193); a removed patient has no name.
 *
 * @phpstan-type AffectedData array{
 *     id: string,
 *     professional_id: string,
 *     kind: string,
 *     patient_id: string|null,
 *     patient_name: string|null,
 *     description: string|null,
 *     date: string,
 *     start: string,
 *     end: string,
 *     status: string,
 *     problems: list<string>,
 * }
 */
final readonly class AffectedAppointments
{
    public function __construct(private ClinicPatients $patients) {}

    /**
     * @param  list<array{0: Appointment, 1: list<string>}>  $entries  each appointment with the codes of what it now meets
     * @return list<AffectedData>
     */
    public function list(array $entries): array
    {
        $patientIds = [];

        foreach ($entries as [$appointment]) {
            $patientId = $appointment->patientId();

            if ($patientId !== null) {
                $patientIds[$patientId->value] = $patientId;
            }
        }

        $names = $patientIds === [] ? [] : $this->patients->activeNames(array_values($patientIds));

        return array_map(static fn (array $entry): array => self::of($entry[0], $entry[1], $names), $entries);
    }

    /**
     * @param  list<string>  $problems
     * @param  array<string, string>  $names  patient id => name
     * @return AffectedData
     */
    private static function of(Appointment $appointment, array $problems, array $names): array
    {
        $time = $appointment->time();
        $patientId = $appointment->patientId();

        return [
            'id' => $appointment->id()->value,
            'professional_id' => $appointment->professionalId()->value,
            'kind' => $appointment->kind()->value,
            'patient_id' => $patientId?->value,
            'patient_name' => $patientId === null ? null : ($names[$patientId->value] ?? null),
            'description' => $appointment->description()?->value,
            'date' => $time->date->value,
            'start' => $time->start->value(),
            'end' => $time->end->value(),
            'status' => $appointment->status()->value,
            'problems' => $problems,
        ];
    }
}
