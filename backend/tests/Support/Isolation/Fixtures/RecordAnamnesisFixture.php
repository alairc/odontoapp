<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** POST patients/{patient}/anamnesis: a version filled at the clinic, with the declaration (RN-PRO-015). */
final class RecordAnamnesisFixture extends ClinicPatientFixture
{
    protected function payload(): array
    {
        return ['answers' => ['smoker' => 'no'], 'declared' => true];
    }
}
