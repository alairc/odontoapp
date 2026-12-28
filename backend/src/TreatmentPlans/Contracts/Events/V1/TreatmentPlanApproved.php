<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Contracts\Events\V1;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Event\IntegrationEvent;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A budget was approved (RN-PLA-021): its value is fixed and the financial
 * module opens the installments confirmed on approval, already checked
 * (RN-FIN-001 to RN-FIN-006), with the first one paid when there was a down
 * payment (RN-FIN-004). Dates "Y-m-d" in the clinic, money in cents, no
 * clinical content (S-10).
 *
 * @phpstan-type InstallmentData array{number: int, amount_cents: int, due_date: string, payment_method: string}
 */
final readonly class TreatmentPlanApproved implements IntegrationEvent
{
    /**
     * @param  list<InstallmentData>  $installments
     */
    public function __construct(
        private Uuid $eventId,
        private DateTimeImmutable $occurredAt,
        public Uuid $planId,
        public Uuid $patientId,
        public string $number,
        public Uuid $responsibleId,
        public Uuid $priceTableId,
        public int $totalCents,
        public string $approvedOn,
        public Uuid $approvedBy,
        public string $paymentMethod,
        public bool $downPayment,
        public array $installments,
    ) {}

    public static function name(): string
    {
        return 'treatment_plans.plan_approved.v1';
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
            'responsible_id' => $this->responsibleId->value,
            'price_table_id' => $this->priceTableId->value,
            'total_cents' => $this->totalCents,
            'approved_on' => $this->approvedOn,
            'approved_by' => $this->approvedBy->value,
            'payment_method' => $this->paymentMethod,
            'down_payment' => $this->downPayment,
            'installments' => $this->installments,
        ];
    }
}
