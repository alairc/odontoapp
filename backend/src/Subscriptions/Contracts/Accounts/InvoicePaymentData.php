<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

/** The payment of an invoice as typed in the backoffice (RN-ASS-053). */
final readonly class InvoicePaymentData
{
    /**
     * @param  string  $paidOn  Y-m-d
     * @param  string  $method  pix, bank_transfer, boleto, card, cash or other
     * @param  int|null  $amountCents  null when nothing was typed
     */
    public function __construct(
        public string $paidOn,
        public string $method,
        public ?int $amountCents,
        public ?string $note = null,
    ) {}
}
