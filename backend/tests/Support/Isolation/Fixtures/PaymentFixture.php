<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Receivables\StoredAccount;

/** treatment-plans/{plan}/installments/{installment}/payments: R$ 100,00 by PIX today on the second installment (RN-FIN-010). */
final class PaymentFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $plan = StoredAccount::open($clinicId, $titular);

        return new CrossTenantCall(
            ['plan' => $plan->value, 'installment' => StoredAccount::installment($clinicId, $plan, 2)],
            ['paid_on' => app(Clock::class)->today()->format('Y-m-d'), 'payment_method' => 'pix', 'amount_cents' => 10000],
        );
    }
}
