<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\AnamnesisInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Scheduling\AppointmentInput;

/** POST anamnesis-links/{link}/revoke: an open link of a patient of the clinic. */
final class RevokeAnamnesisLinkFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall(['link' => AnamnesisInput::link($clinicId, AppointmentInput::patient($clinicId), $titular)->value], []);
    }
}
