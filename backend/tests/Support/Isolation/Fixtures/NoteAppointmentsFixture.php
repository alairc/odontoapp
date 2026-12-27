<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** GET patients/{patient}/clinical-notes/appointments: the patient's appointments of today (RN-PRO-006). */
final class NoteAppointmentsFixture extends ClinicPatientFixture
{
    protected function payload(): array
    {
        return ['date' => '2026-01-01'];
    }
}
