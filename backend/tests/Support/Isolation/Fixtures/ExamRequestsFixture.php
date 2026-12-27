<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

/** GET patients/{patient}/exam-requests: the exam requests of a patient. */
final class ExamRequestsFixture extends ClinicPatientFixture
{
    protected function payload(): array
    {
        return [];
    }
}
