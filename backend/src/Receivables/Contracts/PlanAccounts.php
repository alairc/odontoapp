<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Contracts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What the financial module knows of a plan's account, for the changes of an
 * approved plan in TreatmentPlans (RN-PLA-033, RN-PLA-041), read in the same
 * transaction.
 */
interface PlanAccounts
{
    /**
     * What was paid for the plan, reversed payments left out (RN-FIN-021);
     * null while its account was not opened yet.
     */
    public function paidCents(Uuid $planId): ?int;
}
