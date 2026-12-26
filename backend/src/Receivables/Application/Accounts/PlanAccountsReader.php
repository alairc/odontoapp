<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Accounts;

use OdontoApp\Receivables\Contracts\PlanAccounts;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The PlanAccounts contract, over the accounts of the current clinic (ADR-0004). */
final readonly class PlanAccountsReader implements PlanAccounts
{
    public function __construct(private PlanAccountRepository $accounts) {}

    public function paidCents(Uuid $planId): ?int
    {
        return $this->accounts->find($planId)?->paid()->cents;
    }
}
