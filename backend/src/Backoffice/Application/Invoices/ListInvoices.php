<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Invoices;

use OdontoApp\Clinics\Contracts\Accounts\AccountRecord;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;

/** The invoices of one account or of all, by state, 25 a page, the newest first (RN-BKO-029). */
#[RequiresOperator]
final readonly class ListInvoices
{
    public const int PER_PAGE = 25;

    public function __construct(
        private AccountInvoices $invoices,
        private ClinicAccounts $accounts,
        private OperatorGate $operators,
    ) {}

    /**
     * @param  string|null  $state  a constant of InvoiceRecord; null for every one
     *
     * @throws DomainException OPERATOR_REQUIRED
     */
    public function handle(?Uuid $clinicId, ?string $state, int $page): InvoiceList
    {
        $this->operators->operatorId();

        $page = max(1, $page);
        $found = $this->invoices->search($clinicId, $state, $page, self::PER_PAGE);
        $clinics = [];

        foreach ($found->invoices as $invoice) {
            $clinics[$invoice->clinicId->value] = $invoice->clinicId;
        }

        return new InvoiceList($found->invoices, self::names($this->accounts, array_values($clinics)), $found->total, $page, self::PER_PAGE);
    }

    /**
     * @param  list<Uuid>  $clinicIds
     * @return array<string, string> trade name by clinic_id, in the order of the names
     */
    public static function names(ClinicAccounts $accounts, array $clinicIds): array
    {
        if ($clinicIds === []) {
            return [];
        }

        $found = $accounts->search('', $clinicIds, 1, count($clinicIds))->accounts;

        return array_combine(
            array_map(static fn (AccountRecord $account): string => $account->clinicId->value, $found),
            array_map(static fn (AccountRecord $account): string => $account->profile->tradeName, $found),
        );
    }
}
