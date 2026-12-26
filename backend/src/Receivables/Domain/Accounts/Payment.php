<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Domain\Accounts;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** A payment received for an installment (RN-FIN-004, RN-FIN-010): never deleted (RN-FIN-014). */
final readonly class Payment
{
    public function __construct(
        public Uuid $id,
        public Money $amount,
        public DateTimeImmutable $paidOn,
        public PaymentMethod $method,
        public Uuid $recordedBy,
        public DateTimeImmutable $recordedAt,
    ) {}
}
