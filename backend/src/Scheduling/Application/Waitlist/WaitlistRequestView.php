<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Waitlist;

use DateTimeZone;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\WaitlistRequest;
use OdontoApp\Scheduling\Domain\Weekday;

/**
 * A waiting-list request as the API shows it (T-183). `status` is `expired`
 * for an open request past its last day; a removed patient has no name nor
 * phone.
 *
 * @phpstan-type WaitlistRequestData array{
 *     id: string,
 *     patient_id: string,
 *     patient_name: string|null,
 *     patient_phone: string|null,
 *     professional_id: string|null,
 *     weekdays: list<int>,
 *     shift: string,
 *     until: string|null,
 *     note: string|null,
 *     status: string,
 *     appointment_id: string|null,
 *     created_at: string,
 *     closed_at: string|null,
 *     version: int,
 * }
 */
final class WaitlistRequestView
{
    /**
     * @param  array<string, array{name: string, phone: string|null}>  $contacts
     * @return WaitlistRequestData
     */
    public static function of(WaitlistRequest $request, array $contacts, CalendarDate $today, DateTimeZone $timeZone): array
    {
        $contact = $contacts[$request->patientId()->value] ?? null;

        return [
            'id' => $request->id()->value,
            'patient_id' => $request->patientId()->value,
            'patient_name' => $contact['name'] ?? null,
            'patient_phone' => $contact['phone'] ?? null,
            'professional_id' => $request->professionalId()?->value,
            'weekdays' => array_map(static fn (Weekday $day): int => $day->value, $request->weekdays()),
            'shift' => $request->shift()->value,
            'until' => $request->until()?->value,
            'note' => $request->note()?->value,
            'status' => $request->isExpired($today) ? 'expired' : $request->status()->value,
            'appointment_id' => $request->appointmentId()?->value,
            'created_at' => $request->createdAt()->setTimezone($timeZone)->format(DATE_ATOM),
            'closed_at' => $request->closedAt()?->setTimezone($timeZone)->format(DATE_ATOM),
            'version' => $request->version(),
        ];
    }
}
