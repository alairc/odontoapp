<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\PrescriptionTemplateStore;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** prescription-templates/{template}: a template of the clinic, at version 1; the body serves both PUT and DELETE. */
final class PrescriptionTemplateFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $id = PrescriptionTemplateStore::stored($clinicId, 'Amoxicilina '.bin2hex(random_bytes(3)));

        return new CrossTenantCall(['template' => $id->value], ['version' => 1, 'name' => 'Amoxicilina', 'use' => 'internal']);
    }
}
