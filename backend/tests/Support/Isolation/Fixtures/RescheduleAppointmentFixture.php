<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** PUT appointments/{appointment}/time: later on the same day, which is free. */
final class RescheduleAppointmentFixture extends ClinicAppointmentFixture
{
    protected function payload(string $date): array
    {
        return ['version' => 1, 'date' => $date, 'start' => '18:00', 'end' => '18:30'];
    }
}
