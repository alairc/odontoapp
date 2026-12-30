<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Invoices;

use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;

/** One invoice with its history (RN-BKO-029). */
#[RequiresOperator]
final readonly class GetInvoice
{
    public function __construct(
        private AccountInvoices $invoices,
        private ClinicAccounts $accounts,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED or INVOICE_NOT_FOUND
     */
    public function handle(Uuid $invoiceId): InvoiceDetails
    {
        $this->operators->operatorId();

        $invoice = $this->invoices->find($invoiceId)
            ?? throw DomainException::notFound('INVOICE_NOT_FOUND', 'Fatura não encontrada.');

        return new InvoiceDetails($invoice, ListInvoices::names($this->accounts, [$invoice->clinicId])[$invoice->clinicId->value] ?? '—', $this->invoices->reversals($invoice));
    }
}
