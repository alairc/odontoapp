<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Contracts\Events\V1;

/** An appointment went back to scheduled: unconfirmed, or a cancelled or missed one booked again (RN-AGE-030, T-167). */
final readonly class AppointmentReturnedToScheduled extends AppointmentEvent
{
    public static function name(): string
    {
        return 'scheduling.appointment_returned_to_scheduled.v1';
    }
}
