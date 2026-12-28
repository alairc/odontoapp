<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Domain\Accounts;

/** How much of an installment was paid (RN-FIN-013), or cancelled with the plan (RN-PLA-040). */
enum InstallmentStatus: string
{
    case Open = 'open';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Cancelled = 'cancelled';
}
