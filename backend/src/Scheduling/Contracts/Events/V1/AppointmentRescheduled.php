<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Contracts\Events\V1;

/** An appointment moved to another time on the same agenda; the old time is free (RN-AGE-013, T-167). */
final readonly class AppointmentRescheduled extends AppointmentEvent
{
    public static function name(): string
    {
        return 'scheduling.appointment_rescheduled.v1';
    }
}
