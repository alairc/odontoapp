<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Invoices;

use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;

/** One page of the invoices, with the names of their accounts (RN-BKO-029). */
final readonly class InvoiceList
{
    /**
     * @param  list<InvoiceRecord>  $invoices
     * @param  array<string, string>  $accountNames  trade name by clinic_id
     */
    public function __construct(
        public array $invoices,
        public array $accountNames,
        public int $total,
        public int $page,
        public int $perPage,
    ) {}
}
