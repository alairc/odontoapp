<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** PUT appointments/{appointment}/note: a new note. */
final class AppointmentNoteFixture extends ClinicAppointmentFixture
{
    protected function payload(string $date): array
    {
        return ['version' => 1, 'note' => 'Trazer exames'];
    }
}
