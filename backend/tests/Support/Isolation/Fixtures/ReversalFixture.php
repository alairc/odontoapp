<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Receivables\StoredAccount;

/** treatment-plans/{plan}/payments/{payment}/reversal: the down payment, reversed with a reason (RN-FIN-014). */
final class ReversalFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $plan = StoredAccount::open($clinicId, $titular, downPayment: true);
        $payment = StoredAccount::find($clinicId, $plan)->installments()[0]->payments[0]->id->value;

        return new CrossTenantCall(['plan' => $plan->value, 'payment' => $payment], ['reason' => 'Lançado em duplicidade.']);
    }
}
