<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** GET patients/{patient}/anamnesis: the anamnesis of a patient (RN-PRO-012). */
final class AnamnesisFixture extends ClinicPatientFixture
{
    protected function payload(): array
    {
        return [];
    }
}
