<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

/**
 * What the user typed for a budget, as it came (RN-PLA-001 to 015). To change
 * a draft, the request replaces the notes, the discount and the items; the
 * responsible, the table, the date and the validity, left out, stay (T-271).
 */
final readonly class PlanInput
{
    /**
     * @param  list<PlanItemInput>  $items
     */
    public function __construct(
        public ?string $responsibleId,
        public ?string $priceTableId,
        public ?string $planDate,
        public ?string $notes,
        public ?int $validityDays,
        public ?string $discountKind,
        public ?int $discountValue,
        public array $items,
    ) {}
}
