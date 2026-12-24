<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamCatalogInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** PUT exam-groups/{group}/exams/{exam}: inactivates an exam of a group at version 1 (RN-PRO-020). */
final class ChangeCatalogExamFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $stored = ExamCatalogInput::stored($clinicId, 'Tomografia '.bin2hex(random_bytes(3)), ['Tomografia de feixe cônico' => true]);

        return new CrossTenantCall(
            ['group' => $stored['group']->value, 'exam' => $stored['exams']['Tomografia de feixe cônico']->value],
            ['version' => 1, 'name' => 'Tomografia de feixe cônico', 'active' => false],
        );
    }
}
