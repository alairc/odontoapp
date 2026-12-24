<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamFileInput;
use Tests\Support\ClinicalRecords\ExamRequestInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Scheduling\AppointmentInput;

/** exam-files/{file}: a PNG result of a request of today, for a patient of the clinic (link, removal). */
class ExamFileFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $request = ExamRequestInput::stored($clinicId, AppointmentInput::patient($clinicId), $titular);
        $file = ExamFileInput::stored($clinicId, $request, $titular);

        return new CrossTenantCall(['file' => $file->value], $this->payload($file));
    }

    /**
     * @return array<string, mixed>
     */
    protected function payload(Uuid $file): array
    {
        return [];
    }
}
