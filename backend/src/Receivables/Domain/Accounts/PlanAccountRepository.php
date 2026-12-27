<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Domain\Accounts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The accounts of the current clinic's approved plans (ADR-0004). */
interface PlanAccountRepository
{
    /** The account of a plan; null while the plan is not approved, or for another clinic's. */
    public function find(Uuid $planId): ?PlanAccount;

    /** Stores a new account with its installments and payments. */
    public function add(PlanAccount $account): void;
}
