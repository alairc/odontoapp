<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Receivables\StoredAccount;

/** treatment-plans/{plan}/installments/{installment}/invoice: the first installment marked as invoiced (RN-FIN-012). */
final class InvoiceFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $plan = StoredAccount::open($clinicId, $titular);

        return new CrossTenantCall(['plan' => $plan->value, 'installment' => StoredAccount::installment($clinicId, $plan, 1)], ['invoice_issued' => true]);
    }
}
