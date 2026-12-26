<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Receivables\StoredAccount;
use Tests\Support\TreatmentPlans\StoredPlan;

/** treatment-plans/{plan}/amendments and amendment-preview: an approved plan of the titular with its account, its item kept as it is (RN-PLA-033). */
final class AmendmentFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $plan = StoredPlan::approved($clinicId, $titular);
        StoredAccount::open($clinicId, $titular, planId: $plan);
        $item = StoredPlan::find($clinicId, $plan)->items()[0]->id->value;

        return new CrossTenantCall(['plan' => $plan->value], ['version' => 2, 'items' => [['id' => $item]]]);
    }
}
