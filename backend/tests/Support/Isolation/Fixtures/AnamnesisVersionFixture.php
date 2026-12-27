<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\AnamnesisInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Scheduling\AppointmentInput;

/** GET anamnesis/{anamnesis}: a version filled at the clinic. */
final class AnamnesisVersionFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall(['anamnesis' => AnamnesisInput::atClinic($clinicId, AppointmentInput::patient($clinicId), $titular)->value], []);
    }
}
