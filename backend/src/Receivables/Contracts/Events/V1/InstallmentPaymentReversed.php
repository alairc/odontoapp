<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Contracts\Events\V1;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A whole payment was reversed (RN-FIN-014, RN-FIN-015): it no longer counts.
 * The reason stays in the audit, not in the event. Money in cents; balance
 * and open amount after the reversal.
 */
final readonly class InstallmentPaymentReversed implements IntegrationEvent
{
    public function __construct(
        private Uuid $eventId,
        private DateTimeImmutable $occurredAt,
        public Uuid $paymentId,
        public Uuid $installmentId,
        public int $installmentNumber,
        public Uuid $planId,
        public Uuid $patientId,
        public int $amountCents,
        public int $balanceCents,
        public int $planOpenCents,
        public Uuid $reversedBy,
    ) {}

    public static function name(): string
    {
        return 'receivables.installment_payment_reversed.v1';
    }

    public function eventId(): Uuid
    {
        return $this->eventId;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return [
            'payment_id' => $this->paymentId->value,
            'installment_id' => $this->installmentId->value,
            'installment_number' => $this->installmentNumber,
            'plan_id' => $this->planId->value,
            'patient_id' => $this->patientId->value,
            'amount_cents' => $this->amountCents,
            'balance_cents' => $this->balanceCents,
            'plan_open_cents' => $this->planOpenCents,
            'reversed_by' => $this->reversedBy->value,
        ];
    }
}
