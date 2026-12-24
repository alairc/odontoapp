<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamRequestInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Scheduling\AppointmentInput;

/**
 * exam-requests/{request}: a request of today by the titular, for a patient
 * of the clinic, without results (GET, DELETE) or with them (annul,
 * RN-PRO-023); a new request is at version 1.
 */
class ExamRequestFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $id = ExamRequestInput::stored($clinicId, AppointmentInput::patient($clinicId), $titular);

        return new CrossTenantCall(['request' => $id->value], ['version' => 1]);
    }
}
