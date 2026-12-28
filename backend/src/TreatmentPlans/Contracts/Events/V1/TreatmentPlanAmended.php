<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Contracts\Events\V1;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The items of an approved plan changed by an amendment (RN-PLA-030,
 * RN-PLA-033): the financial module takes the new value into the
 * installments not paid, or into a new installment, with the due date and
 * method given, when every one is paid. Dates "Y-m-d" in the clinic, money in
 * cents, no clinical content (S-10).
 */
final readonly class TreatmentPlanAmended implements IntegrationEvent
{
    public function __construct(
        private Uuid $eventId,
        private DateTimeImmutable $occurredAt,
        public Uuid $planId,
        public Uuid $patientId,
        public string $number,
        public int $previousTotalCents,
        public int $totalCents,
        public string $amendedOn,
        public Uuid $amendedBy,
        public ?string $newInstallmentDueDate,
        public ?string $newInstallmentPaymentMethod,
    ) {}

    public static function name(): string
    {
        return 'treatment_plans.plan_amended.v1';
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
            'previous_total_cents' => $this->previousTotalCents,
            'total_cents' => $this->totalCents,
            'amended_on' => $this->amendedOn,
            'amended_by' => $this->amendedBy->value,
            'new_installment_due_date' => $this->newInstallmentDueDate,
            'new_installment_payment_method' => $this->newInstallmentPaymentMethod,
        ];
    }
}
