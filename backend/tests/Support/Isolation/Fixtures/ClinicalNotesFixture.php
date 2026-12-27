<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** GET patients/{patient}/clinical-notes: the evolutions of a patient. */
final class ClinicalNotesFixture extends ClinicPatientFixture
{
    protected function payload(): array
    {
        return [];
    }
}
