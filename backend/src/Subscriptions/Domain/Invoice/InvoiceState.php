<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Invoice;

use DateTimeImmutable;

/**
 * Where an invoice is on a day (RN-ASS-060, RN-ASS-061): what was done to it
 * and, while open, the due date. Never stored (ADR-0013 §3).
 */
enum InvoiceState: string
{
    case Open = 'open';
    case InGrace = 'in_grace';
    case Delinquent = 'delinquent';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    /**
     * @param  DateTimeImmutable  $dueOn  midnight UTC
     * @param  DateTimeImmutable  $today  midnight UTC of the calendar of the clinic (TrialPeriod::day)
     */
    public static function on(InvoiceStatus $status, DateTimeImmutable $dueOn, DateTimeImmutable $today): self
    {
        return match (true) {
            $status === InvoiceStatus::Paid => self::Paid,
            $status === InvoiceStatus::Cancelled => self::Cancelled,
            $today <= $dueOn => self::Open,
            $today <= Invoice::lastDayOfGrace($dueOn) => self::InGrace,
            default => self::Delinquent,
        };
    }
}
