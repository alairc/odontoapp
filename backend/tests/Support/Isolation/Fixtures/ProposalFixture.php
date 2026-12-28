<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\TreatmentPlans\StoredPlan;

/** treatment-plans/{plan}/installment-proposal: a budget of the titular split in 3 installments by PIX (RN-FIN-001). */
final class ProposalFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall(['plan' => StoredPlan::approvable($clinicId, $titular)->value], ['payment_method' => 'pix', 'installments_count' => 3]);
    }
}
