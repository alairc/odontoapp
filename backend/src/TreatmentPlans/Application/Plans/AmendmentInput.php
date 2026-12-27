<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

/**
 * An amendment as typed (RN-PLA-033): the version seen, the plan's items as
 * they become, and the due date and method of a new installment, used only
 * when every installment is paid.
 */
final readonly class AmendmentInput
{
    /**
     * @param  list<PlanItemInput>  $items
     */
    public function __construct(
        public int $version,
        public array $items,
        public ?string $newInstallmentDueDate,
        public ?string $newInstallmentPaymentMethod,
    ) {}
}
