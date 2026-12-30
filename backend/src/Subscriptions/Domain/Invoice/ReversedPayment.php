<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Invoice;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** A payment taken back (RN-ASS-054): its record stays, with the reason. */
final readonly class ReversedPayment
{
    public function __construct(
        public Uuid $paymentId,
        public string $reason,
        public DateTimeImmutable $reversedAt,
    ) {}
}
