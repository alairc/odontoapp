<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamFileInput;
use Tests\Support\Isolation\CrossTenantCall;

/** POST exam-requests/{request}/files: a PNG, multipart (RN-PRO-031). */
final class UploadExamFileFixture extends ExamRequestFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall(parent::create($clinicId, $titular)->parameters, [], ['file' => ExamFileInput::upload()]);
    }
}
