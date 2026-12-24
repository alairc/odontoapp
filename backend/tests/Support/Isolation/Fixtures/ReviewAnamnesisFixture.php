<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Authorization\CallerFixture;
use Tests\Support\ClinicalRecords\AnamnesisInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Scheduling\AppointmentInput;

/** POST anamnesis/{anamnesis}/review: a version the patient filled, reviewed by a Professional (RN-PRO-014, D-081). */
final class ReviewAnamnesisFixture implements CallerFixture, CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall(['anamnesis' => AnamnesisInput::byPatient($clinicId, AppointmentInput::patient($clinicId))->value], []);
    }

    public function caller(Uuid $clinicId, Uuid $titular): Uuid
    {
        return IdentityInput::professionalOf($clinicId, $titular, 'dentista.'.bin2hex(random_bytes(4)).'@clinica.example');
    }

    public function createFor(Uuid $clinicId, Uuid $titular, Uuid $caller): CrossTenantCall
    {
        return $this->create($clinicId, $titular);
    }
}
