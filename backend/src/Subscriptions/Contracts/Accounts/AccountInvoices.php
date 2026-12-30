<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The invoices as the backoffice manages them (RN-ASS-050 to RN-ASS-057,
 * RN-BKO-029). Writes are use cases that ask for the operator; reads cross
 * accounts through a view that only the backoffice role may read (T-100).
 */
interface AccountInvoices
{
    /**
     * The newest first. The states here follow the calendar of Brasília, where
     * the operators work; find() follows the one of the clinic.
     *
     * @param  string|null  $state  a constant of InvoiceRecord; null for every one
     */
    public function search(?Uuid $clinicId, ?string $state, int $page, int $perPage): InvoicePage;

    /** The overdue ones that block nobody yet (RN-ASS-060), the nearest to the block first; states as in search(). */
    public function inGrace(int $limit): InvoicePage;

    public function find(Uuid $invoiceId): ?InvoiceRecord;

    /** @return list<ReversedPaymentRecord> the payments taken back from an invoice, the oldest first */
    public function reversals(InvoiceRecord $invoice): array;

    /**
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED, INVOICE_NOT_FOUND, INVOICE_NOT_OPEN,
     *                         PAYMENT_AMOUNT_MISMATCH or PAYMENT_DATE_IN_FUTURE
     */
    public function recordPayment(Uuid $clinicId, Uuid $invoiceId, InvoicePaymentData $payment): void;

    /**
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, INVOICE_NOT_FOUND or INVOICE_NOT_PAID
     */
    public function reversePayment(Uuid $clinicId, Uuid $invoiceId, string $reason): void;

    /**
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, INVOICE_NOT_FOUND, INVOICE_NOT_OPEN,
     *                         DISCOUNT_INVALID or DISCOUNT_TOO_HIGH
     */
    public function grantDiscount(Uuid $clinicId, Uuid $invoiceId, ?int $discountCents, string $reason): void;

    /**
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, INVOICE_NOT_FOUND or INVOICE_NOT_OPEN
     */
    public function cancel(Uuid $clinicId, Uuid $invoiceId, string $reason): void;

    /**
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED, INVOICE_NOT_FOUND, INVOICE_CANCELLED,
     *                         FISCAL_NOTE_DATE_IN_FUTURE or FILE_STORAGE_UNAVAILABLE
     */
    public function registerFiscalNote(Uuid $clinicId, Uuid $invoiceId, FiscalNoteData $note): void;

    /** The instructions of payment of the e-mails (RN-ASS-052); null while nobody wrote them. */
    public function paymentInstructions(): ?string;

    /**
     * @throws DomainException OPERATOR_REQUIRED, PAYMENT_INSTRUCTIONS_REQUIRED or PAYMENT_INSTRUCTIONS_TOO_LONG
     */
    public function updatePaymentInstructions(string $text): void;
}
