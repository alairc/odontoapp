<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Contracts\Events\V1;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A payment of an installment was recorded (RN-FIN-015), partial or whole
 * (RN-FIN-013), the down payment on approval included (RN-FIN-004). Dates
 * "Y-m-d" in the clinic, money in cents; balance and open amount after it.
 */
final readonly class InstallmentPaid implements IntegrationEvent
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
        public string $paidOn,
        public string $paymentMethod,
        public int $balanceCents,
        public int $planOpenCents,
        public Uuid $recordedBy,
    ) {}

    public static function name(): string
    {
        return 'receivables.installment_paid.v1';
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
            'paid_on' => $this->paidOn,
            'payment_method' => $this->paymentMethod,
            'balance_cents' => $this->balanceCents,
            'plan_open_cents' => $this->planOpenCents,
            'recorded_by' => $this->recordedBy->value,
        ];
    }
}
