<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Invoices;

use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\ReversedPaymentRecord;

/** An invoice on its page, with the payments taken back (RN-ASS-054). */
final readonly class InvoiceDetails
{
    /**
     * @param  list<ReversedPaymentRecord>  $reversals
     */
    public function __construct(
        public InvoiceRecord $invoice,
        public string $accountName,
        public array $reversals,
    ) {}
}
