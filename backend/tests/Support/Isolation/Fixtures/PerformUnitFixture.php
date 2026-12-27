<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\TreatmentPlans\StoredPlan;

/** treatment-plans/{plan}/items/{item}/executions: the item of an approved plan of the titular, one unit done today by the titular (RN-PLA-014). */
final class PerformUnitFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $plan = StoredPlan::approved($clinicId, $titular);
        $item = StoredPlan::find($clinicId, $plan)->items()[0]->id->value;

        return new CrossTenantCall(['plan' => $plan->value, 'item' => $item], ['version' => 2, 'professional_id' => $titular->value]);
    }
}
