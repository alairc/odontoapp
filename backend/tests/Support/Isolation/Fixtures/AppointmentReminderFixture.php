<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** PUT appointments/{appointment}/reminder: mark the reminder. */
final class AppointmentReminderFixture extends ClinicAppointmentFixture
{
    protected function payload(string $date): array
    {
        return ['version' => 1, 'done' => true];
    }
}
