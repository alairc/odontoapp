<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\TreatmentPlans\StoredPlan;

/** treatment-plans/{plan}/closure: an approved plan of the titular, closed with a reason (RN-PLA-027). */
final class ClosureFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall(['plan' => StoredPlan::approved($clinicId, $titular)->value], ['version' => 2, 'reason' => 'Paciente mudou de cidade.']);
    }
}
