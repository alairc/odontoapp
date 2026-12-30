<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

/** One page of a list of invoices, with the total that matched (RN-BKO-029). */
final readonly class InvoicePage
{
    /**
     * @param  list<InvoiceRecord>  $invoices
     */
    public function __construct(
        public array $invoices,
        public int $total,
    ) {}
}
