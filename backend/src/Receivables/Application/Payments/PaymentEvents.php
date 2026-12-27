<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Payments;

use OdontoApp\Receivables\Contracts\Events\V1\InstallmentPaid;
use OdontoApp\Receivables\Contracts\Events\V1\InstallmentPaymentReversed;
use OdontoApp\Receivables\Domain\Accounts\Installment;
use OdontoApp\Receivables\Domain\Accounts\Payment;
use OdontoApp\Receivables\Domain\Accounts\PlanAccount;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The V1 events of a payment (RN-FIN-015), built from the account after the change. */
final readonly class PaymentEvents
{
    public function __construct(private Clock $clock) {}

    public function paid(PlanAccount $account, Installment $installment, Payment $payment): InstallmentPaid
    {
        return new InstallmentPaid(
            Uuid::generate($this->clock),
            $this->clock->now(),
            $payment->id,
            $installment->id,
            $installment->number,
            $account->id(),
            $account->patientId(),
            $payment->amount->cents,
            $payment->paidOn->format('Y-m-d'),
            $payment->method->value,
            $installment->balance()->cents,
            $account->openAmount()->cents,
            $payment->recordedBy,
        );
    }

    public function reversed(PlanAccount $account, Installment $installment, Payment $payment, Uuid $by): InstallmentPaymentReversed
    {
        return new InstallmentPaymentReversed(
            Uuid::generate($this->clock),
            $this->clock->now(),
            $payment->id,
            $installment->id,
            $installment->number,
            $account->id(),
            $account->patientId(),
            $payment->amount->cents,
            $installment->balance()->cents,
            $account->openAmount()->cents,
            $by,
        );
    }
}
