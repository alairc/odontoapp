<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Contracts\Events\V1;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * An approved plan was cancelled (RN-PLA-040): the financial module cancels
 * the installments not settled and keeps the paid ones. What was paid split
 * between refund and retention (RN-PLA-041). Date "Y-m-d" in the clinic,
 * money in cents, no clinical content and no reason text (S-10).
 */
final readonly class TreatmentPlanCancelled implements IntegrationEvent
{
    public function __construct(
        private Uuid $eventId,
        private DateTimeImmutable $occurredAt,
        public Uuid $planId,
        public Uuid $patientId,
        public string $number,
        public string $cancelledOn,
        public Uuid $cancelledBy,
        public int $paidCents,
        public int $refundCents,
        public int $retainedCents,
    ) {}

    public static function name(): string
    {
        return 'treatment_plans.plan_cancelled.v1';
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
            'plan_id' => $this->planId->value,
            'patient_id' => $this->patientId->value,
            'number' => $this->number,
            'cancelled_on' => $this->cancelledOn,
            'cancelled_by' => $this->cancelledBy->value,
            'paid_cents' => $this->paidCents,
            'refund_cents' => $this->refundCents,
            'retained_cents' => $this->retainedCents,
        ];
    }
}
