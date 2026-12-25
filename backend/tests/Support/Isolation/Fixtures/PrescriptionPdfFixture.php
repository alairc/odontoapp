<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\StoredPrescription;
use Tests\Support\Isolation\CrossTenantCall;

/** GET prescriptions/{prescription}/pdf: a prescription issued by the titular, a Professional with a CRO/UF (RN-PRO-046). */
final class PrescriptionPdfFixture extends PrescriptionFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $call = $this->of($clinicId, $titular);
        StoredPrescription::issue($clinicId, new Uuid($call->parameters['prescription']));

        return new CrossTenantCall($call->parameters);
    }
}
