<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\Plans;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanApproval;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanNumber;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanText;

/**
 * A treatment plan of a patient (PRD-006 §2). Every plan is born a budget
 * (draft, RN-PLA-020), with its number (RN-PLA-006): while a draft, its terms
 * and items change freely, the price table included (RN-PLA-015). The value is
 * the sum of the items less the discount, never below zero (RN-PLA-012).
 *
 * A draft is refused by the patient, with an optional reason, and stays in the
 * history (RN-PLA-024), or discarded by the clinic, as created by mistake
 * (RN-PLA-025, RN-PLA-040). Neither goes back.
 *
 * Approving fixes the items and the value, with the payment terms
 * (RN-PLA-021): a percent discount freezes at the amount it had (RN-PLA-012).
 */
final class TreatmentPlan extends AggregateRoot
{
    public const int MAX_ITEMS = 100;

    /**
     * @param  list<PlanItem>  $items
     */
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $patientId,
        private readonly PlanNumber $number,
        private PlanTerms $terms,
        private array $items,
        private PlanStatus $status,
        private ?PlanText $refusalReason,
        private ?Uuid $closedBy,
        private ?DateTimeImmutable $closedAt,
        private ?PlanApproval $approval,
        private ?Money $frozenDiscount,
        private readonly Uuid $createdBy,
        private readonly DateTimeImmutable $createdAt,
        private Uuid $updatedBy,
        private DateTimeImmutable $updatedAt,
    ) {}

    /**
     * A new budget (RN-PLA-020).
     *
     * @param  list<PlanItem>  $items
     *
     * @throws DomainException PLAN_ITEMS_LIMIT or DISCOUNT_EXCEEDS_SUBTOTAL
     */
    public static function draft(Uuid $id, Uuid $clinicId, Uuid $patientId, PlanNumber $number, PlanTerms $terms, array $items, Uuid $by, DateTimeImmutable $at): self
    {
        self::check($terms, $items);

        return new self($id, $clinicId, $patientId, $number, $terms, $items, PlanStatus::Draft, null, null, null, null, null, $by, $at, $by, $at);
    }

    /**
     * @param  list<PlanItem>  $items
     */
    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $patientId,
        PlanNumber $number,
        PlanTerms $terms,
        array $items,
        PlanStatus $status,
        ?PlanText $refusalReason,
        ?Uuid $closedBy,
        ?DateTimeImmutable $closedAt,
        ?PlanApproval $approval,
        ?Money $frozenDiscount,
        Uuid $createdBy,
        DateTimeImmutable $createdAt,
        Uuid $updatedBy,
        DateTimeImmutable $updatedAt,
        int $version,
    ): self {
        $plan = new self($id, $clinicId, $patientId, $number, $terms, $items, $status, $refusalReason, $closedBy, $closedAt, $approval, $frozenDiscount, $createdBy, $createdAt, $updatedBy, $updatedAt);
        $plan->restoreVersion($version);

        return $plan;
    }

    /**
     * What every draft must keep (RN-PLA-012): at most MAX_ITEMS items, and a
     * discount no greater than the subtotal.
     *
     * @param  list<PlanItem>  $items
     *
     * @throws DomainException PLAN_ITEMS_LIMIT or DISCOUNT_EXCEEDS_SUBTOTAL
     */
    public static function check(PlanTerms $terms, array $items): void
    {
        if (count($items) > self::MAX_ITEMS) {
            throw DomainException::businessRule('PLAN_ITEMS_LIMIT', 'Um plano pode ter no máximo 100 itens.', new Violation('PLAN_ITEMS_LIMIT', 'Um plano pode ter no máximo 100 itens.', 'items'));
        }

        $subtotal = self::sumOf($items);

        if ($terms->discount !== null && $terms->discount->amountOf($subtotal)->greaterThan($subtotal)) {
            $message = 'O desconto não pode ser maior que a soma dos itens.';

            throw DomainException::businessRule('DISCOUNT_EXCEEDS_SUBTOTAL', $message, new Violation('DISCOUNT_EXCEEDS_SUBTOTAL', $message, 'discount.value'));
        }
    }

    /**
     * Changes the draft freely (RN-PLA-015, RN-PLA-020).
     *
     * @param  list<PlanItem>  $items
     *
     * @throws DomainException VERSION_CONFLICT, PLAN_NOT_DRAFT, PLAN_ITEMS_LIMIT or DISCOUNT_EXCEEDS_SUBTOTAL
     */
    public function change(int $seenVersion, PlanTerms $terms, array $items, Uuid $by, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);
        $this->assertDraft();
        self::check($terms, $items);

        $this->terms = $terms;
        $this->items = $items;
        $this->updatedBy = $by;
        $this->updatedAt = $at;
    }

    /**
     * The patient refused the budget (RN-PLA-024): it leaves the open plans
     * and stays in the history, with its items and values.
     *
     * @throws DomainException VERSION_CONFLICT or PLAN_NOT_DRAFT
     */
    public function refuse(int $seenVersion, ?PlanText $reason, Uuid $by, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);
        $this->assertDraft();

        $this->status = PlanStatus::Refused;
        $this->refusalReason = $reason;
        $this->close($by, $at);
    }

    /**
     * The clinic gives up the budget, as created by mistake (RN-PLA-024,
     * RN-PLA-040). Its number is not reused (RN-PLA-006).
     *
     * @throws DomainException VERSION_CONFLICT or PLAN_NOT_DRAFT
     */
    public function discard(int $seenVersion, Uuid $by, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);
        $this->assertDraft();

        $this->status = PlanStatus::Discarded;
        $this->close($by, $at);
    }

    /**
     * Approves the budget with the payment terms (RN-PLA-021): items and value
     * no longer change here, and a percent discount freezes (RN-PLA-012).
     * Being expired does not prevent it (RN-PLA-026).
     *
     * @throws DomainException VERSION_CONFLICT, PLAN_NOT_DRAFT or PLAN_ITEMS_REQUIRED
     */
    public function approve(int $seenVersion, PlanApproval $approval): void
    {
        $this->assertVersion($seenVersion);
        $this->assertDraft();
        $this->assertApprovable();

        $this->frozenDiscount = $this->discountAmount();
        $this->status = PlanStatus::Approved;
        $this->approval = $approval;
        $this->updatedBy = $approval->by;
        $this->updatedAt = $approval->at;
    }

    /**
     * A plan is approved with at least one item (RN-PLA-004).
     *
     * @throws DomainException PLAN_ITEMS_REQUIRED
     */
    public function assertApprovable(): void
    {
        if ($this->items === []) {
            $message = 'Inclua ao menos um procedimento para aprovar o plano.';

            throw DomainException::businessRule('PLAN_ITEMS_REQUIRED', $message, new Violation('PLAN_ITEMS_REQUIRED', $message, 'items'));
        }
    }

    /**
     * @throws DomainException PLAN_NOT_DRAFT
     */
    public function assertDraft(): void
    {
        if (! $this->isDraft()) {
            throw DomainException::businessRule('PLAN_NOT_DRAFT', 'Este orçamento já foi aprovado, recusado ou descartado e não muda mais por aqui.');
        }
    }

    public function isDraft(): bool
    {
        return $this->status === PlanStatus::Draft;
    }

    public function isResponsible(Uuid $userId): bool
    {
        return $this->terms->responsibleId->equals($userId);
    }

    /** Σ (unit price × quantity) of the items. */
    public function subtotal(): Money
    {
        return self::sumOf($this->items);
    }

    /** The discount in money: frozen since the approval (RN-PLA-012). */
    public function discountAmount(): Money
    {
        return $this->frozenDiscount ?? $this->terms->discount?->amountOf($this->subtotal()) ?? Money::zero();
    }

    /** The value of the plan: subtotal less the discount (RN-PLA-012, CA-PLA-001). */
    public function total(): Money
    {
        return $this->subtotal()->subtract($this->discountAmount());
    }

    /** The last day the budget is valid: the plan date plus the validity days (RN-PLA-026). */
    public function validUntil(): DateTimeImmutable
    {
        return $this->terms->planDate->modify("+{$this->terms->validityDays} days");
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function patientId(): Uuid
    {
        return $this->patientId;
    }

    public function number(): PlanNumber
    {
        return $this->number;
    }

    public function terms(): PlanTerms
    {
        return $this->terms;
    }

    /** @return list<PlanItem> in the order typed */
    public function items(): array
    {
        return $this->items;
    }

    public function status(): PlanStatus
    {
        return $this->status;
    }

    public function refusalReason(): ?PlanText
    {
        return $this->refusalReason;
    }

    /** Who refused or discarded the draft. */
    public function closedBy(): ?Uuid
    {
        return $this->closedBy;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    /** The payment terms of an approved plan. */
    public function approval(): ?PlanApproval
    {
        return $this->approval;
    }

    /** The discount amount fixed on approval; null for a draft. */
    public function frozenDiscount(): ?Money
    {
        return $this->frozenDiscount;
    }

    public function createdBy(): Uuid
    {
        return $this->createdBy;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedBy(): Uuid
    {
        return $this->updatedBy;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @param  list<PlanItem>  $items
     */
    private static function sumOf(array $items): Money
    {
        return Money::sum(...array_map(static fn (PlanItem $item): Money => $item->total(), $items));
    }

    private function close(Uuid $by, DateTimeImmutable $at): void
    {
        $this->closedBy = $by;
        $this->closedAt = $at;
        $this->updatedBy = $by;
        $this->updatedAt = $at;
    }
}
