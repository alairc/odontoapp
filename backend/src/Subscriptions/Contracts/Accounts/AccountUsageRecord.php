<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use DateTimeImmutable;

/** What an account used on the last count (RN-BKO-021): totals only, never data of a patient (RN-BKO-027). */
final readonly class AccountUsageRecord
{
    /**
     * @param  int  $patients  not removed
     * @param  int  $appointmentsInMonth  of the month of the count, past and future, without the cancelled ones (D-095)
     * @param  int  $examStorageBytes  every file kept, the removed ones included (RN-ASS-009)
     */
    public function __construct(
        public int $patients,
        public int $appointmentsInMonth,
        public int $examStorageBytes,
        public DateTimeImmutable $countedAt,
    ) {}
}
