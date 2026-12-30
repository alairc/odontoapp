<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use DateTimeImmutable;

/** What falls due in a month (RN-BKO-030, D-095). Cancelled invoices are out. */
final readonly class ExpectedRevenue
{
    /**
     * @param  DateTimeImmutable  $month  its first day, midnight UTC
     * @param  int  $paidCents  invoices due in the month, already paid
     * @param  int  $openCents  invoices due in the month, still unpaid
     * @param  int  $toIssueCents  invoices not issued yet; none for a delinquent or suspended account
     */
    public function __construct(
        public DateTimeImmutable $month,
        public int $paidCents,
        public int $openCents,
        public int $toIssueCents,
    ) {}

    public function totalCents(): int
    {
        return $this->paidCents + $this->openCents + $this->toIssueCents;
    }
}
