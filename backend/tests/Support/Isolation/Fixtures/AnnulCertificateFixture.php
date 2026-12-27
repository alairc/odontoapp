<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Authorization\CallerFixture;
use Tests\Support\ClinicalRecords\CertificateInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantCall;

/**
 * POST certificates/{certificate}/annul: an issued certificate (version 2),
 * annulled with the reason by its Professional (RN-PRO-046).
 */
final class AnnulCertificateFixture extends CertificateFixture implements CallerFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return $this->issuedOf($clinicId, $titular);
    }

    public function caller(Uuid $clinicId, Uuid $titular): Uuid
    {
        return IdentityInput::professionalOf($clinicId, $titular, 'dentista.'.bin2hex(random_bytes(4)).'@clinica.example');
    }

    public function createFor(Uuid $clinicId, Uuid $titular, Uuid $caller): CrossTenantCall
    {
        return $this->issuedOf($clinicId, $caller);
    }

    private function issuedOf(Uuid $clinicId, Uuid $professional): CrossTenantCall
    {
        $call = $this->of($clinicId, $professional);
        CertificateInput::issue($clinicId, new Uuid($call->parameters['certificate']));

        return new CrossTenantCall($call->parameters, ['version' => 2, 'reason' => 'Emitido para o paciente errado.']);
    }
}
