<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Contracts\Events\V1;

/** An appointment was cancelled; its time is free (RN-AGE-032, RN-AGE-034). */
final readonly class AppointmentCancelled extends AppointmentEvent
{
    public static function name(): string
    {
        return 'scheduling.appointment_cancelled.v1';
    }
}
