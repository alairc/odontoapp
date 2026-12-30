<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ManageInvoices;

use DateTimeImmutable;
use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;

/**
 * Takes back a recorded payment, with a reason and a recent second factor
 * (RN-ASS-054, RN-BKO-016). The invoice is open again with its original due
 * date: past the grace, the account is delinquent at once.
 */
#[RequiresOperator(stepUp: true)]
final readonly class ReversePayment
{
    public function __construct(
        private InvoiceDesk $desk,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, CLINIC_NOT_FOUND,
     *                         INVOICE_NOT_FOUND or INVOICE_NOT_PAID
     */
    public function handle(Uuid $clinicId, Uuid $invoiceId, string $reason): void
    {
        $operator = $this->operators->operatorId(stepUp: true);
        $reason = AuditReason::required($reason);

        $this->desk->change($clinicId, $invoiceId, $operator, 'invoice_payment_reversed', static function (Invoice $invoice, DateTimeImmutable $now) use ($reason): array {
            $invoice->reversePayment($reason, $now);

            return ['reason' => $reason];
        });
    }
}
