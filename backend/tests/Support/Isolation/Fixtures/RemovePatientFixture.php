<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** DELETE patients/{patient} */
final class RemovePatientFixture extends ClinicPatientFixture
{
    protected function payload(): array
    {
        return [];
    }
}
