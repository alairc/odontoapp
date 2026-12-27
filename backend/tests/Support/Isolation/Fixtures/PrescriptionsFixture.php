<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** GET patients/{patient}/prescriptions: the prescriptions of a patient. */
final class PrescriptionsFixture extends ClinicPatientFixture
{
    protected function payload(): array
    {
        return [];
    }
}
