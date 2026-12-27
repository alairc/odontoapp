<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

use OdontoApp\Receivables\Contracts\InstallmentSchedules;

/**
 * What the user confirms on approval (RN-PLA-021): the plan's method, and
 * either the number of installments and the first due date, for the even
 * proposal (RN-FIN-001, RN-FIN-002), or each installment as edited
 * (RN-FIN-003); and whether the first one is paid now (RN-FIN-004).
 *
 * @phpstan-import-type InstallmentInputData from InstallmentSchedules
 */
final readonly class ApprovalInput
{
    /**
     * @param  list<InstallmentInputData>|null  $installments
     */
    public function __construct(
        public int $version,
        public ?string $paymentMethod,
        public ?int $installmentsCount = null,
        public ?string $firstDueDate = null,
        public ?array $installments = null,
        public bool $downPayment = false,
    ) {}
}
