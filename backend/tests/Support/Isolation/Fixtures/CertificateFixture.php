<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\CertificateInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Scheduling\AppointmentInput;

/**
 * certificates/{certificate}: a draft of today by the titular, for a patient
 * of the clinic (GET, PUT, DELETE), at version 1, or issued (annul, RN-PRO-046).
 */
class CertificateFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return $this->of($clinicId, $titular);
    }

    /** A draft of the given Professional, with the body that changes it. */
    protected function of(Uuid $clinicId, Uuid $professional): CrossTenantCall
    {
        $id = CertificateInput::draft($clinicId, AppointmentInput::patient($clinicId), $professional);

        return new CrossTenantCall(['certificate' => $id->value], [
            'version' => 1,
            'professional_id' => $professional->value,
            'date' => app(Clock::class)->today()->format('Y-m-d'),
        ]);
    }
}
