<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\CertificateInput;
use Tests\Support\Isolation\CrossTenantCall;

/** GET certificates/{certificate}/pdf: a certificate issued by the titular, a Professional with a CRO/UF (RN-PRO-046). */
final class CertificatePdfFixture extends CertificateFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $call = $this->of($clinicId, $titular);
        CertificateInput::issue($clinicId, new Uuid($call->parameters['certificate']));

        return new CrossTenantCall($call->parameters);
    }
}
