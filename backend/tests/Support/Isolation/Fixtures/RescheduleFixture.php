<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Receivables\StoredAccount;

/** treatment-plans/{plan}/installments/{installment}: the second installment due in 40 days, by boleto (RN-FIN-007). */
final class RescheduleFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $plan = StoredAccount::open($clinicId, $titular);

        return new CrossTenantCall(
            ['plan' => $plan->value, 'installment' => StoredAccount::installment($clinicId, $plan, 2)],
            ['version' => 1, 'due_date' => app(Clock::class)->today()->modify('+40 days')->format('Y-m-d'), 'payment_method' => 'boleto'],
        );
    }
}
