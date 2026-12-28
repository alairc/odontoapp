<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\Plans;

use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Domain\ValueObject\ItemCancellation;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanText;
use OdontoApp\TreatmentPlans\Domain\ValueObject\Quantity;
use OdontoApp\TreatmentPlans\Domain\ValueObject\ToothSelection;
use OdontoApp\TreatmentPlans\Domain\ValueObject\UnitPrice;

/**
 * An item of a plan (RN-PLA-010 to 013): the procedure of the catalog it came
 * from, its description and unit price as copied then and edited in the plan,
 * the quantity and, optionally, the teeth or region. An item of an approved
 * plan may be cancelled (RN-PLA-027, RN-PLA-033).
 */
final readonly class PlanItem
{
    public function __construct(
        public Uuid $id,
        public Uuid $procedureId,
        public PlanText $description,
        public UnitPrice $unitPrice,
        public Quantity $quantity,
        public ToothSelection $place,
        public ?ItemCancellation $cancellation = null,
    ) {}

    /** Unit price × quantity. */
    public function total(): Money
    {
        return $this->unitPrice->amount->multiply($this->quantity->value);
    }

    /** What the item adds to the plan's value: nothing once cancelled by an amendment (RN-PLA-033). */
    public function billed(): Money
    {
        return $this->cancellation === null || $this->cancellation->keepsValue ? $this->total() : Money::zero();
    }

    /** The same procedure, text, price and place, and the same quantity unless told to ignore it. */
    public function sameAs(self $other, bool $ignoringQuantity = false): bool
    {
        return $this->procedureId->equals($other->procedureId)
            && $this->description->value === $other->description->value
            && $this->unitPrice->amount->equals($other->unitPrice->amount)
            && ($ignoringQuantity || $this->quantity->value === $other->quantity->value)
            && $this->place->teeth === $other->place->teeth
            && $this->place->region === $other->place->region
            && $this->place->faceCodes() === $other->place->faceCodes();
    }

    public function isCancelled(): bool
    {
        return $this->cancellation !== null;
    }

    public function cancelled(ItemCancellation $cancellation): self
    {
        return new self($this->id, $this->procedureId, $this->description, $this->unitPrice, $this->quantity, $this->place, $cancellation);
    }
}
