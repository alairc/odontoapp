<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Receivables\StoredAccount;
use Tests\Support\TreatmentPlans\StoredPlan;

/** treatment-plans/{plan}/cancellation: an approved plan of the titular with its account, nothing paid, cancelled with a reason (RN-PLA-040). */
final class CancellationFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $plan = StoredPlan::approved($clinicId, $titular);
        StoredAccount::open($clinicId, $titular, planId: $plan);

        return new CrossTenantCall(['plan' => $plan->value], ['version' => 2, 'reason' => 'Paciente desistiu do tratamento.']);
    }
}
