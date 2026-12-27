<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamCatalogInput;
use Tests\Support\Isolation\CrossTenantCall;

/** POST patients/{patient}/exam-requests: one active exam of the catalog, requested by the titular, a Professional (D-074). */
final class RequestExamsFixture extends ClinicPatientFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $call = parent::create($clinicId, $titular);
        $catalog = ExamCatalogInput::stored($clinicId, 'Radiografias '.bin2hex(random_bytes(3)), ['Radiografia periapical' => true]);

        return new CrossTenantCall($call->parameters, [
            'requester_id' => $titular->value,
            'date' => app(Clock::class)->today()->format('Y-m-d'),
            'exam_ids' => [$catalog['exams']['Radiografia periapical']->value],
        ]);
    }

    protected function payload(): array
    {
        return [];
    }
}
