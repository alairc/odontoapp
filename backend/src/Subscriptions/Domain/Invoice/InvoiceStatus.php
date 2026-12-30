<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Invoice;

/** What was done to an invoice (RN-ASS-051). Being late comes from the dates (ADR-0013 §3). */
enum InvoiceStatus: string
{
    case Open = 'open';
    case Paid = 'paid';
    case Cancelled = 'cancelled';
}
