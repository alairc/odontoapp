<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** GET patients/{patient}/treatment-plans: the plans of a patient (RN-PLA-005). */
final class PatientPlansFixture extends ClinicPatientFixture
{
    protected function payload(): array
    {
        return [];
    }
}
