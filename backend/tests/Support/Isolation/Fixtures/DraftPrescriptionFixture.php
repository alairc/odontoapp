<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\StoredPrescription;
use Tests\Support\Isolation\CrossTenantCall;

/** POST patients/{patient}/prescriptions: a draft with one item for the titular, a Professional (RN-PRO-046). */
final class DraftPrescriptionFixture extends ClinicPatientFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $call = parent::create($clinicId, $titular);

        return new CrossTenantCall($call->parameters, [
            'professional_id' => $titular->value,
            'items' => [StoredPrescription::ITEM],
        ]);
    }

    protected function payload(): array
    {
        return [];
    }
}
