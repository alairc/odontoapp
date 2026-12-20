<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\Scheduling\Domain\Appointment;

/**
 * Active appointments a change of the agenda left in the way, for the
 * reception to reschedule or keep: a one-off block over them (RN-AGE-023) or a
 * new grid they no longer fit (RN-AGE-007, D-064). Nothing is moved or
 * cancelled by itself.
 *
 * @phpstan-type AffectedData array{
 *     id: string,
 *     kind: string,
 *     patient_id: string|null,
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
    /**
     * @param  list<string>  $problems  the codes of what the appointment now meets
     * @return AffectedData
     */
    public static function of(Appointment $appointment, array $problems): array
    {
        $time = $appointment->time();

        return [
            'id' => $appointment->id()->value,
            'kind' => $appointment->kind()->value,
            'patient_id' => $appointment->patientId()?->value,
            'description' => $appointment->description()?->value,
            'date' => $time->date->value,
            'start' => $time->start->value(),
            'end' => $time->end->value(),
            'status' => $appointment->status()->value,
            'problems' => $problems,
        ];
    }
}
