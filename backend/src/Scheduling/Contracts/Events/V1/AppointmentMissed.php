<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Contracts\Events\V1;

/** The patient missed the appointment; its time is free (RN-AGE-032, RN-AGE-034). */
final readonly class AppointmentMissed extends AppointmentEvent
{
    public static function name(): string
    {
        return 'scheduling.appointment_missed.v1';
    }
}
