<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Contracts\Events\V1;

/** An appointment was confirmed (RN-AGE-034). */
final readonly class AppointmentConfirmed extends AppointmentEvent
{
    public static function name(): string
    {
        return 'scheduling.appointment_confirmed.v1';
    }
}
