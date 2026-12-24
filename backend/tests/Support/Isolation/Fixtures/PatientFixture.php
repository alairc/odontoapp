<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** GET patients/{patient} */
final class PatientFixture extends ClinicPatientFixture
{
    protected function payload(): array
    {
        return [];
    }
}
