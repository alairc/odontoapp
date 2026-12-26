<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

/**
 * An item of a budget as the user typed it (RN-PLA-010, 011, 013): an item of
 * the plan, by its id, or a new one, by the procedure of the catalog. A
 * description, price or quantity left out keeps what the item has, or what
 * the catalog gives a new one (T-271).
 */
final readonly class PlanItemInput
{
    /**
     * @param  list<mixed>  $teeth
     * @param  list<mixed>  $faces
     */
    public function __construct(
        public ?string $id,
        public ?string $procedureId,
        public ?string $description,
        public ?int $unitPriceCents,
        public ?int $quantity,
        public array $teeth,
        public ?string $region,
        public array $faces,
    ) {}
}
