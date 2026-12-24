<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamCatalogInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** exam-groups/{group}: an empty group at version 1; the body serves PUT and DELETE (RN-PRO-020). */
final class ExamGroupFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $stored = ExamCatalogInput::stored($clinicId, 'Fotografias '.bin2hex(random_bytes(3)));

        return new CrossTenantCall(['group' => $stored['group']->value], ['version' => 1, 'name' => 'Fotografias intraorais '.bin2hex(random_bytes(3))]);
    }
}
