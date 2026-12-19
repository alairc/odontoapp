<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** PUT patients/{patient} */
final class UpdatePatientFixture extends ClinicPatientFixture
{
    protected function payload(): array
    {
        return ['name' => 'Beatriz Nunes Rocha Lima', 'version' => 1];
    }
}
