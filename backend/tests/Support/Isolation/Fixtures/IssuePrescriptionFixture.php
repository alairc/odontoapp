<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Authorization\CallerFixture;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantCall;

/** POST prescriptions/{prescription}/issue: a draft issued by its Professional, who has a CRO/UF (RN-PRO-046, CA-PRO-005). */
final class IssuePrescriptionFixture extends PrescriptionFixture implements CallerFixture
{
    public function caller(Uuid $clinicId, Uuid $titular): Uuid
    {
        return IdentityInput::professionalOf($clinicId, $titular, 'dentista.'.bin2hex(random_bytes(4)).'@clinica.example');
    }

    public function createFor(Uuid $clinicId, Uuid $titular, Uuid $caller): CrossTenantCall
    {
        $call = $this->of($clinicId, $caller);

        return new CrossTenantCall($call->parameters, ['version' => 1]);
    }
}
