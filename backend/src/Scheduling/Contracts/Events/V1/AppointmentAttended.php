<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Contracts\Events\V1;

/** The patient was attended: the only status that counts as attendance (RN-AGE-034, RN-AGE-035). */
final readonly class AppointmentAttended extends AppointmentEvent
{
    public static function name(): string
    {
        return 'scheduling.appointment_attended.v1';
    }
}
