<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** GET patients/{patient}/certificates: the certificates of a patient. */
final class CertificatesFixture extends ClinicPatientFixture
{
    protected function payload(): array
    {
        return [];
    }
}
