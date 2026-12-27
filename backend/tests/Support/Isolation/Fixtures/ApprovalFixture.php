<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\TreatmentPlans\StoredPlan;

/** treatment-plans/{plan}/approval: a budget of the titular with one item, approved in 3 installments by PIX (RN-PLA-021). */
final class ApprovalFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall(['plan' => StoredPlan::approvable($clinicId, $titular)->value], ['version' => 1, 'payment_method' => 'pix', 'installments_count' => 3]);
    }
}
