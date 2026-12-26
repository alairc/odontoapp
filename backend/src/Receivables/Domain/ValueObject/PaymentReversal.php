<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Domain\ValueObject;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Who reversed a payment, when and why (RN-FIN-014). */
final readonly class PaymentReversal
{
    public function __construct(
        public Uuid $by,
        public DateTimeImmutable $at,
        public ReversalReason $reason,
    ) {}
}
