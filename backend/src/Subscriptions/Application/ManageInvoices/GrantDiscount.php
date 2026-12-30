<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ManageInvoices;

use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;

/** Gives a discount on an open invoice, with a reason (RN-ASS-054). */
#[RequiresOperator]
final readonly class GrantDiscount
{
    public function __construct(
        private InvoiceDesk $desk,
        private OperatorGate $operators,
    ) {}

    /**
     * @param  int|null  $discountCents  null when nothing was typed
     *
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, CLINIC_NOT_FOUND, INVOICE_NOT_FOUND,
     *                         INVOICE_NOT_OPEN, DISCOUNT_INVALID or DISCOUNT_TOO_HIGH
     */
    public function handle(Uuid $clinicId, Uuid $invoiceId, ?int $discountCents, string $reason): void
    {
        $operator = $this->operators->operatorId();
        $reason = AuditReason::required($reason);
        $discount = Money::fromCents($discountCents ?? 0);

        $this->desk->change($clinicId, $invoiceId, $operator, 'invoice_discounted', static function (Invoice $invoice) use ($discount, $reason): array {
            $invoice->grantDiscount($discount, $reason);

            return ['discount_cents' => $discount->cents, 'reason' => $reason];
        });
    }
}
