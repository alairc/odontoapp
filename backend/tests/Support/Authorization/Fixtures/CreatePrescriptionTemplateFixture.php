<?php

declare(strict_types=1);

namespace Tests\Support\Authorization\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** POST prescription-templates: a new template of internal use (RN-PRO-040). */
final class CreatePrescriptionTemplateFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall([], ['name' => 'Ibuprofeno '.bin2hex(random_bytes(3)), 'use' => 'internal']);
    }
}
