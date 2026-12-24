<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamCatalogInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** POST exam-groups/{group}/exams: a new exam in a group at version 1 (RN-PRO-020). */
final class AddCatalogExamFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $stored = ExamCatalogInput::stored($clinicId, 'Radiografias '.bin2hex(random_bytes(3)));

        return new CrossTenantCall(['group' => $stored['group']->value], ['version' => 1, 'name' => 'Radiografia oclusal']);
    }
}
