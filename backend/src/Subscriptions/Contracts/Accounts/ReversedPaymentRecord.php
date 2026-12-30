<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use DateTimeImmutable;

/** A payment taken back, kept in the history of the invoice (RN-ASS-054). */
final readonly class ReversedPaymentRecord
{
    public function __construct(
        public DateTimeImmutable $paidOn,
        public int $amountCents,
        public DateTimeImmutable $reversedAt,
        public string $reason,
    ) {}
}
