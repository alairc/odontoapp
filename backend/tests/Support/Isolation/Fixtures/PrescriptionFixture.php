<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\StoredPrescription;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Scheduling\AppointmentInput;

/**
 * prescriptions/{prescription}: a draft by the titular, for a patient of the
 * clinic (GET, PUT, DELETE), at version 1.
 */
class PrescriptionFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return $this->of($clinicId, $titular);
    }

    /** A draft of the given Professional, with the body that changes it. */
    protected function of(Uuid $clinicId, Uuid $professional): CrossTenantCall
    {
        $id = StoredPrescription::draft($clinicId, AppointmentInput::patient($clinicId), $professional);

        return new CrossTenantCall(['prescription' => $id->value], [
            'version' => 1,
            'professional_id' => $professional->value,
            'items' => [StoredPrescription::ITEM],
        ]);
    }
}
