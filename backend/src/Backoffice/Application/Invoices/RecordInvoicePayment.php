<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Invoices;

use OdontoApp\Backoffice\Application\Accounts\AccountAudit;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoicePaymentData;

/** Records the payment of an invoice (RN-ASS-053, RN-BKO-029). */
#[RequiresOperator]
final readonly class RecordInvoicePayment
{
    public function __construct(
        private AccountInvoices $invoices,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED, INVOICE_NOT_FOUND, INVOICE_NOT_OPEN,
     *                         PAYMENT_AMOUNT_MISMATCH or PAYMENT_DATE_IN_FUTURE
     */
    public function handle(Uuid $clinicId, Uuid $invoiceId, InvoicePaymentData $payment, string $ip): void
    {
        $operator = $this->operators->operatorId();

        $this->invoices->recordPayment($clinicId, $invoiceId, $payment);
        $this->audit->record('backoffice.invoice_paid', $operator, $ip, $clinicId, metadata: ['invoice_id' => $invoiceId->value, 'amount_cents' => $payment->amountCents]);
    }
}
