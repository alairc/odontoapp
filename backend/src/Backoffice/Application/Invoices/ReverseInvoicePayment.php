<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Invoices;

use OdontoApp\Backoffice\Application\Accounts\AccountAudit;
use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;

/** Takes back a recorded payment, with a reason and a new code (RN-ASS-054, RN-BKO-016). */
#[RequiresOperator(stepUp: true)]
final readonly class ReverseInvoicePayment
{
    public function __construct(
        private AccountInvoices $invoices,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, INVOICE_NOT_FOUND or INVOICE_NOT_PAID
     */
    public function handle(Uuid $clinicId, Uuid $invoiceId, string $reason, string $ip): void
    {
        $operator = $this->operators->operatorId(stepUp: true);
        $reason = AuditReason::required($reason);

        $this->invoices->reversePayment($clinicId, $invoiceId, $reason);
        $this->audit->record('backoffice.invoice_payment_reversed', $operator, $ip, $clinicId, $reason, ['invoice_id' => $invoiceId->value]);
    }
}
