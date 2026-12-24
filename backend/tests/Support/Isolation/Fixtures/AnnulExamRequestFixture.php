<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamRequestInput;
use Tests\Support\Isolation\CrossTenantCall;

/** POST exam-requests/{request}/annul: a request with a result, annulled with the reason (RN-PRO-023). */
final class AnnulExamRequestFixture extends ExamRequestFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $call = parent::create($clinicId, $titular);
        ExamRequestInput::withResults($clinicId, new Uuid($call->parameters['request']));

        return new CrossTenantCall($call->parameters, ['version' => 1, 'reason' => 'Solicitada para o paciente errado.']);
    }
}
