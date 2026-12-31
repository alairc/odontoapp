<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Plans;

use OdontoApp\Backoffice\Application\Invoices\ListInvoices;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanChanges;

/** The requests of the clinics to change plans, 25 a page; the open ones from the oldest (RN-BKO-019). */
#[RequiresOperator]
final readonly class ListPlanChanges
{
    public const int PER_PAGE = 25;

    public function __construct(
        private PlanChanges $changes,
        private ClinicAccounts $accounts,
        private OperatorGate $operators,
    ) {}

    /**
     * @param  string|null  $status  open, confirmed, rejected or replaced; null for every one
     *
     * @throws DomainException OPERATOR_REQUIRED
     */
    public function handle(?string $status, int $page): PlanChangeList
    {
        $this->operators->operatorId();
        $page = max(1, $page);
        $found = $this->changes->search($status, $page, self::PER_PAGE);
        $clinics = [];

        foreach ($found->requests as $request) {
            $clinics[$request->clinicId->value] = $request->clinicId;
        }

        return new PlanChangeList($found->requests, ListInvoices::names($this->accounts, array_values($clinics)), $found->total, $page, self::PER_PAGE);
    }
}
