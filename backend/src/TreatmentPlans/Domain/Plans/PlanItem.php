<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\Plans;

use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanText;
use OdontoApp\TreatmentPlans\Domain\ValueObject\Quantity;
use OdontoApp\TreatmentPlans\Domain\ValueObject\ToothSelection;
use OdontoApp\TreatmentPlans\Domain\ValueObject\UnitPrice;

/**
 * An item of a plan (RN-PLA-010 to 013): the procedure of the catalog it came
 * from, its description and unit price as copied then and edited in the plan,
 * the quantity and, optionally, the teeth or region.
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
    ) {}

    /** Unit price × quantity. */
    public function total(): Money
    {
        return $this->unitPrice->amount->multiply($this->quantity->value);
    }
}
