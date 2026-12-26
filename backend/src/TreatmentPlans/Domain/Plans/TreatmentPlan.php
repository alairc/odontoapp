<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\Plans;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Domain\ValueObject\ItemCancellation;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanApproval;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanNumber;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanRefund;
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
 * Then each unit of an item is done, or undone, with date and Professional
 * (RN-PLA-014), and the plan is concluded by itself when every item is done
 * or cancelled, or by closing the treatment with a reason, which cancels the
 * pending items and keeps the value (RN-PLA-027). Undoing a unit of a plan
 * concluded by itself opens it again (T-290).
 *
 * An approved plan is never deleted: it is cancelled with a reason, and what
 * was paid splits between refund and retention (RN-PLA-040, RN-PLA-041).
 * Its items change by amendment: new items, pending items cancelled, and
 * quantity and price of pending items; a unit done never changes
 * (RN-PLA-030, RN-PLA-033).
 */
final class TreatmentPlan extends AggregateRoot
{
    public const int MAX_ITEMS = 100;

    /**
     * @param  list<PlanItem>  $items
     * @param  list<ItemExecution>  $executions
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
        private array $executions,
        private ?PlanText $closureReason,
        private ?PlanRefund $refund,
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

        return new self($id, $clinicId, $patientId, $number, $terms, $items, PlanStatus::Draft, null, null, null, null, null, [], null, null, $by, $at, $by, $at);
    }

    /**
     * @param  list<PlanItem>  $items
     * @param  list<ItemExecution>  $executions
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
        array $executions,
        ?PlanText $closureReason,
        ?PlanRefund $refund,
        Uuid $createdBy,
        DateTimeImmutable $createdAt,
        Uuid $updatedBy,
        DateTimeImmutable $updatedAt,
        int $version,
    ): self {
        $plan = new self($id, $clinicId, $patientId, $number, $terms, $items, $status, $refusalReason, $closedBy, $closedAt, $approval, $frozenDiscount, $executions, $closureReason, $refund, $createdBy, $createdAt, $updatedBy, $updatedAt);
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
     * @throws DomainException VERSION_CONFLICT, PLAN_APPROVED_CANNOT_BE_DELETED or PLAN_NOT_DRAFT
     */
    public function discard(int $seenVersion, Uuid $by, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);

        if ($this->isUnderway()) {
            throw DomainException::businessRule('PLAN_APPROVED_CANNOT_BE_DELETED', 'Plano aprovado não é excluído: cancele-o informando o motivo.');
        }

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

    /**
     * Marks one unit of an item as done (RN-PLA-014), on a date not in the
     * future, in an approved or concluded plan.
     *
     * @throws DomainException VERSION_CONFLICT, PLAN_NOT_APPROVED, PLAN_ITEM_NOT_FOUND, ITEM_CANCELLED, ITEM_ALREADY_DONE or EXECUTION_DATE_IN_FUTURE
     */
    public function performUnit(int $seenVersion, ItemExecution $execution, DateTimeImmutable $today): void
    {
        $this->assertVersion($seenVersion);
        $this->assertUnderway();
        $item = $this->item($execution->itemId);

        if ($item->isCancelled()) {
            throw DomainException::conflict('ITEM_CANCELLED', 'Este item foi cancelado e não tem mais execução.');
        }

        if ($this->doneUnits($item) >= $item->quantity->value) {
            throw DomainException::conflict('ITEM_ALREADY_DONE', 'Todas as unidades deste item já foram realizadas.');
        }

        self::checkPerformedOn($execution->performedOn, $today);

        $this->executions[] = $execution;
        $this->touch($execution->recordedBy, $execution->recordedAt);
    }

    /**
     * A unit is done today or before (RN-PLA-014).
     *
     * @throws DomainException EXECUTION_DATE_IN_FUTURE on performed_on
     */
    public static function checkPerformedOn(DateTimeImmutable $performedOn, DateTimeImmutable $today): void
    {
        if ($performedOn->format('Y-m-d') > $today->format('Y-m-d')) {
            $message = 'A data da execução não pode ser futura.';

            throw DomainException::businessRule('EXECUTION_DATE_IN_FUTURE', $message, new Violation('EXECUTION_DATE_IN_FUTURE', $message, 'performed_on'));
        }
    }

    /**
     * Undoes a unit done, keeping its record (RN-PLA-014).
     *
     * @throws DomainException VERSION_CONFLICT, PLAN_NOT_APPROVED, EXECUTION_NOT_FOUND or EXECUTION_ALREADY_UNDONE
     */
    public function undoUnit(int $seenVersion, Uuid $executionId, Uuid $by, DateTimeImmutable $at): ItemExecution
    {
        $this->assertVersion($seenVersion);
        $this->assertUnderway();

        foreach ($this->executions as $n => $execution) {
            if (! $execution->id->equals($executionId)) {
                continue;
            }

            if ($execution->isUndone()) {
                throw DomainException::conflict('EXECUTION_ALREADY_UNDONE', 'Esta execução já foi desfeita.');
            }

            $this->executions[$n] = $execution->undone($by, $at);
            $this->touch($by, $at);

            return $this->executions[$n];
        }

        throw DomainException::notFound('EXECUTION_NOT_FOUND', 'Execução não encontrada.');
    }

    /**
     * "Encerrar tratamento" (RN-PLA-027): cancels the pending items, keeping
     * the plan's value and the installments, and concludes the plan.
     *
     * @throws DomainException VERSION_CONFLICT, PLAN_NOT_APPROVED or PLAN_ALREADY_CONCLUDED
     */
    public function closeTreatment(int $seenVersion, PlanText $reason, Uuid $by, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);
        $this->assertUnderway();

        if ($this->status === PlanStatus::Concluded) {
            throw DomainException::conflict('PLAN_ALREADY_CONCLUDED', 'Este plano já está concluído.');
        }

        $this->items = array_map(
            fn (PlanItem $item): PlanItem => $this->itemStatus($item) === ItemStatus::Pending ? $item->cancelled(new ItemCancellation($by, $at, true)) : $item,
            $this->items,
        );
        $this->status = PlanStatus::Concluded;
        $this->closureReason = $reason;
        $this->close($by, $at);
    }

    /**
     * Amends the items of an approved or concluded plan (RN-PLA-030,
     * RN-PLA-033), given in the order typed: an item of the plan left out is
     * cancelled and leaves the value, unless it has units done; an item with
     * units done only changes its quantity, never below them; a cancelled one
     * stays as it is; the others are new. The frozen discount stays and is
     * never greater than the items. The plan concludes, or opens again, by
     * what is left pending (RN-PLA-027).
     *
     * @param  list<PlanItem>  $items
     *
     * @throws DomainException VERSION_CONFLICT, PLAN_NOT_APPROVED, PLAN_ITEMS_LIMIT, DISCOUNT_EXCEEDS_SUBTOTAL,
     *                         or VALIDATION_FAILED with PLAN_ITEM_EXECUTED, PLAN_ITEM_CANCELLED or QUANTITY_BELOW_DONE
     */
    public function amend(int $seenVersion, array $items, Uuid $by, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);
        $this->assertUnderway();

        $typed = [];

        foreach ($items as $n => $item) {
            $typed[$item->id->value] = [$n, $item];
        }

        $violations = [];
        $amended = [];

        foreach ($this->items as $current) {
            [$n, $changed] = $typed[$current->id->value] ?? [null, null];
            unset($typed[$current->id->value]);
            $done = $this->doneUnits($current);

            if ($current->isCancelled()) {
                if ($changed !== null && ! $changed->sameAs($current)) {
                    $violations[] = new Violation('PLAN_ITEM_CANCELLED', 'Este item foi cancelado e não muda mais.', "items.{$n}");
                }

                $amended[] = $current;
            } elseif ($changed === null && $done > 0) {
                $violations[] = new Violation('PLAN_ITEM_EXECUTED', "\"{$current->description->value}\" tem unidades realizadas e não sai do plano: reduza a quantidade.", 'items');
                $amended[] = $current;
            } elseif ($changed === null) {
                $amended[] = $current->cancelled(new ItemCancellation($by, $at, false));
            } elseif ($done > 0 && ! $changed->sameAs($current, ignoringQuantity: true)) {
                $violations[] = new Violation('PLAN_ITEM_EXECUTED', 'Este item tem unidades realizadas: só a quantidade muda.', "items.{$n}");
                $amended[] = $current;
            } elseif ($changed->quantity->value < $done) {
                $violations[] = new Violation('QUANTITY_BELOW_DONE', "A quantidade não pode ficar abaixo das {$done} unidades realizadas.", "items.{$n}.quantity");
                $amended[] = $current;
            } else {
                $amended[] = $changed;
            }
        }

        if ($violations !== []) {
            throw DomainException::businessRule('VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', ...$violations);
        }

        $amended = [...$amended, ...array_column($typed, 1)];

        if (count($amended) > self::MAX_ITEMS) {
            throw DomainException::businessRule('PLAN_ITEMS_LIMIT', 'Um plano pode ter no máximo 100 itens.', new Violation('PLAN_ITEMS_LIMIT', 'Um plano pode ter no máximo 100 itens.', 'items'));
        }

        if ($this->discountAmount()->greaterThan(self::sumOf($amended))) {
            $message = 'O desconto do plano não pode ser maior que a soma dos itens.';

            throw DomainException::businessRule('DISCOUNT_EXCEEDS_SUBTOTAL', $message, new Violation('DISCOUNT_EXCEEDS_SUBTOTAL', $message, 'items'));
        }

        $this->items = $amended;
        $this->touch($by, $at);
    }

    /**
     * Cancels an approved or concluded plan with a reason (RN-PLA-040); what
     * was paid splits between refund and retention (RN-PLA-041). The
     * financial module cancels the installments not settled.
     *
     * @throws DomainException VERSION_CONFLICT or PLAN_NOT_APPROVED
     */
    public function cancel(int $seenVersion, PlanText $reason, PlanRefund $refund, Uuid $by, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);
        $this->assertUnderway();

        $this->status = PlanStatus::Cancelled;
        $this->closureReason = $reason;
        $this->refund = $refund;
        $this->close($by, $at);
    }

    /**
     * Execution, amendment and cancellation are of an approved plan, concluded included.
     *
     * @throws DomainException PLAN_NOT_APPROVED
     */
    public function assertUnderway(): void
    {
        if (! $this->isUnderway()) {
            throw DomainException::businessRule('PLAN_NOT_APPROVED', 'Só um plano aprovado tem execução, aditivo e cancelamento.');
        }
    }

    public function isUnderway(): bool
    {
        return in_array($this->status, [PlanStatus::Approved, PlanStatus::Concluded], true);
    }

    /**
     * @throws DomainException PLAN_ITEM_NOT_FOUND
     */
    public function item(Uuid $itemId): PlanItem
    {
        foreach ($this->items as $item) {
            if ($item->id->equals($itemId)) {
                return $item;
            }
        }

        throw DomainException::notFound('PLAN_ITEM_NOT_FOUND', 'Item não encontrado no plano.');
    }

    /** Units of the item done and not undone (RN-PLA-014). */
    public function doneUnits(PlanItem $item): int
    {
        return count(array_filter($this->executions, static fn (ItemExecution $execution): bool => $execution->itemId->equals($item->id) && ! $execution->isUndone()));
    }

    public function itemStatus(PlanItem $item): ItemStatus
    {
        return match (true) {
            $item->isCancelled() => ItemStatus::Cancelled,
            $this->doneUnits($item) >= $item->quantity->value => ItemStatus::Done,
            default => ItemStatus::Pending,
        };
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

    /** @return list<ItemExecution> in the order recorded */
    public function executions(): array
    {
        return $this->executions;
    }

    /** Why the treatment was closed (RN-PLA-027) or the plan cancelled (RN-PLA-040). */
    public function closureReason(): ?PlanText
    {
        return $this->closureReason;
    }

    /** The refund and the retention of a cancelled plan (RN-PLA-041). */
    public function refund(): ?PlanRefund
    {
        return $this->refund;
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
        return Money::sum(...array_map(static fn (PlanItem $item): Money => $item->billed(), $items));
    }

    private function close(Uuid $by, DateTimeImmutable $at): void
    {
        $this->closedBy = $by;
        $this->closedAt = $at;
        $this->updatedBy = $by;
        $this->updatedAt = $at;
    }

    /**
     * Records the change and concludes the plan when every item is done or
     * cancelled, or opens it again when one is pending (RN-PLA-027, T-290).
     */
    private function touch(Uuid $by, DateTimeImmutable $at): void
    {
        $this->updatedBy = $by;
        $this->updatedAt = $at;
        $finished = array_all($this->items, fn (PlanItem $item): bool => $this->itemStatus($item) !== ItemStatus::Pending);

        if ($this->status === PlanStatus::Approved && $finished) {
            $this->status = PlanStatus::Concluded;
            $this->closureReason = null;
            $this->close($by, $at);
        } elseif ($this->status === PlanStatus::Concluded && ! $finished) {
            $this->status = PlanStatus::Approved;
            $this->closureReason = null;
            $this->closedBy = null;
            $this->closedAt = null;
        }
    }
}
