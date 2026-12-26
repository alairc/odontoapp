<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\TreatmentPlans\StoredPlan;

/** treatment-plans/{plan}/executions/{execution}: a unit done in an approved plan of the titular, to undo (RN-PLA-014). */
final class UndoUnitFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $plan = StoredPlan::approved($clinicId, $titular, withUnitDone: true);
        $execution = StoredPlan::find($clinicId, $plan)->executions()[0]->id->value;

        return new CrossTenantCall(['plan' => $plan->value, 'execution' => $execution], ['version' => 3]);
    }
}
