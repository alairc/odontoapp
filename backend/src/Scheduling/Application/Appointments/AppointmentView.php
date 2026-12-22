<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use DateTimeZone;
use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\ValueObject\StatusChange;

/**
 * An appointment as the API shows it: day and times on the clinic's clock;
 * instants (the reminder mark, the status changes) in ISO-8601 with the
 * clinic's offset.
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
 *     reminder: array{done_at: string, done_by: string}|null,
 *     status_history: list<array{from: string, to: string, changed_by: string, changed_at: string, reason: string|null}>,
 *     version: int,
 * }
 *
 * One appointment read alone also names who changed it (T-188):
 * @phpstan-type AppointmentDetailData array{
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
 *     reminder: array{done_at: string, done_by: string}|null,
 *     status_history: list<array{from: string, to: string, changed_by: string, changed_at: string, reason: string|null}>,
 *     version: int,
 *     people: array<string, string>,
 * }
 */
final readonly class AppointmentView
{
    /**
     * @param  list<StatusChange>  $history
     * @return AppointmentData
     */
    public static function of(Appointment $appointment, DateTimeZone $timeZone, array $history = []): array
    {
        $time = $appointment->time();
        $reminderAt = $appointment->reminderDoneAt();
        $reminderBy = $appointment->reminderDoneBy();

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
            'reminder' => $reminderAt === null || $reminderBy === null ? null : [
                'done_at' => $reminderAt->setTimezone($timeZone)->format(DATE_ATOM),
                'done_by' => $reminderBy->value,
            ],
            'status_history' => array_map(static fn (StatusChange $change): array => [
                'from' => $change->from->value,
                'to' => $change->to->value,
                'changed_by' => $change->changedBy->value,
                'changed_at' => $change->changedAt->setTimezone($timeZone)->format(DATE_ATOM),
                'reason' => $change->reason?->value,
            ], $history),
            'version' => $appointment->version(),
        ];
    }
}
