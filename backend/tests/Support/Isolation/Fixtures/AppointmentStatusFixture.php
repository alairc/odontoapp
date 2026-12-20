<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** PUT appointments/{appointment}/status: confirm it. */
final class AppointmentStatusFixture extends ClinicAppointmentFixture
{
    protected function payload(string $date): array
    {
        return ['version' => 1, 'status' => 'confirmed'];
    }
}
