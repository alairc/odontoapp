<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\Scheduling\Domain\Appointment;

/**
 * An appointment as the API shows it: day and times on the clinic's clock.
 *
 * @phpstan-type AppointmentData array{
 *     id: string,
 *     professional_id: string,
 *     kind: string,
 *     patient_id: string|null,
 *     description: string|null,
 *     note: string|null,
 *     date: string,
 *     start: string,
 *     end: string,
 *     status: string,
 *     version: int,
 * }
 */
final readonly class AppointmentView
{
    /**
     * @return AppointmentData
     */
    public static function of(Appointment $appointment): array
    {
        $time = $appointment->time();

        return [
            'id' => $appointment->id()->value,
            'professional_id' => $appointment->professionalId()->value,
            'kind' => $appointment->kind()->value,
            'patient_id' => $appointment->patientId()?->value,
            'description' => $appointment->description()?->value,
            'note' => $appointment->note()?->value,
            'date' => $time->date->value,
            'start' => $time->start->value(),
            'end' => $time->end->value(),
            'status' => $appointment->status()->value,
            'version' => $appointment->version(),
        ];
    }
}
