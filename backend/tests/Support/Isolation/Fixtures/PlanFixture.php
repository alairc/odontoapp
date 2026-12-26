<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\TreatmentPlans\StoredPlan;

/** treatment-plans/{plan}: a budget of the titular at version 1; the body serves GET, PUT, DELETE and the refusal (PRD-006 §2). */
final class PlanFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall(['plan' => StoredPlan::draft($clinicId, $titular)->value], ['version' => 1]);
    }
}
