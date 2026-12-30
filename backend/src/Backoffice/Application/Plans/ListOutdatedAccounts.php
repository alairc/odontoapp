<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Plans;

use OdontoApp\Backoffice\Application\Invoices\ListInvoices;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;

/** The accounts still in an older version of a plan, to choose the ones that move (RN-ASS-005). */
#[RequiresOperator]
final readonly class ListOutdatedAccounts
{
    public function __construct(
        private AccountSubscriptions $subscriptions,
        private ClinicAccounts $accounts,
        private OperatorGate $operators,
    ) {}

    /**
     * @return array<string, string> trade name by clinic_id
     *
     * @throws DomainException OPERATOR_REQUIRED
     */
    public function handle(Uuid $planId): array
    {
        $this->operators->operatorId();

        return ListInvoices::names($this->accounts, $this->subscriptions->outdated($planId));
    }
}
