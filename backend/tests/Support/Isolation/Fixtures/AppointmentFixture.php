<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** GET appointments/{appointment} */
final class AppointmentFixture extends ClinicAppointmentFixture
{
    protected function payload(string $date): array
    {
        return [];
    }
}
