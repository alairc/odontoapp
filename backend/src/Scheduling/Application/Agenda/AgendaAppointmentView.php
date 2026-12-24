<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Agenda;

use OdontoApp\Scheduling\Domain\Appointment;

/**
 * An appointment as the grid of the agenda draws it (RN-AGE-044): a treatment
 * with the patient's name and the status, a commitment with its description.
 * The version lets the screen change the status from the grid (T-179).
 *
 * @phpstan-type AgendaAppointmentData array{id: string, kind: string, status: string, start: string, end: string, patient_id: string|null, patient_name: string|null, description: string|null, reminder_done: bool, version: int}
 */
final readonly class AgendaAppointmentView
{
    /**
     * @param  array<string, string>  $names  patient id => name; every patient of the appointment is in it
     * @return AgendaAppointmentData
     */
    public static function of(Appointment $appointment, array $names): array
    {
        $time = $appointment->time();
        $patientId = $appointment->patientId()?->value;

        return [
            'id' => $appointment->id()->value,
            'kind' => $appointment->kind()->value,
            'status' => $appointment->status()->value,
            'start' => $time->start->value(),
            'end' => $time->end->value(),
            'patient_id' => $patientId,
            'patient_name' => $patientId === null ? null : $names[$patientId],
            'description' => $appointment->description()?->value,
            'reminder_done' => $appointment->reminderDoneAt() !== null,
            'version' => $appointment->version(),
        ];
    }
}
