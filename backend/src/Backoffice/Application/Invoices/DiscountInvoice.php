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

/** Gives a discount on an open invoice, with a reason (RN-ASS-054, RN-BKO-029). */
#[RequiresOperator]
final readonly class DiscountInvoice
{
    public function __construct(
        private AccountInvoices $invoices,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, INVOICE_NOT_FOUND, INVOICE_NOT_OPEN,
     *                         DISCOUNT_INVALID or DISCOUNT_TOO_HIGH
     */
    public function handle(Uuid $clinicId, Uuid $invoiceId, ?int $discountCents, string $reason, string $ip): void
    {
        $operator = $this->operators->operatorId();
        $reason = AuditReason::required($reason);

        $this->invoices->grantDiscount($clinicId, $invoiceId, $discountCents, $reason);
        $this->audit->record('backoffice.invoice_discounted', $operator, $ip, $clinicId, $reason, ['invoice_id' => $invoiceId->value, 'discount_cents' => $discountCents]);
    }
}
