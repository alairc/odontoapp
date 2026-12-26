<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Contracts\Events\V1;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Money was refunded to the patient when the plan was cancelled
 * (RN-PLA-041): how much, on which day and how. Date "Y-m-d" in the clinic,
 * money in cents, no clinical content (S-10).
 */
final readonly class PlanRefundRegistered implements IntegrationEvent
{
    public function __construct(
        private Uuid $eventId,
        private DateTimeImmutable $occurredAt,
        public Uuid $planId,
        public Uuid $patientId,
        public string $number,
        public int $refundCents,
        public string $refundedOn,
        public string $paymentMethod,
        public Uuid $registeredBy,
    ) {}

    public static function name(): string
    {
        return 'treatment_plans.plan_refund_registered.v1';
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
            'refund_cents' => $this->refundCents,
            'refunded_on' => $this->refundedOn,
            'payment_method' => $this->paymentMethod,
            'registered_by' => $this->registeredBy->value,
        ];
    }
}
