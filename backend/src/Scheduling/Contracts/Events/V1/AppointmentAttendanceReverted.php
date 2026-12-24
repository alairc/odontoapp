<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Contracts\Events\V1;

/** An attendance marked by mistake went back to confirmed, on the same day (RN-AGE-036). */
final readonly class AppointmentAttendanceReverted extends AppointmentEvent
{
    public static function name(): string
    {
        return 'scheduling.appointment_attendance_reverted.v1';
    }
}
