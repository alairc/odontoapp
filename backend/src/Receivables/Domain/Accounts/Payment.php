<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Domain\Accounts;

use DateTimeImmutable;
use OdontoApp\Receivables\Domain\ValueObject\PaymentReversal;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A payment received for an installment (RN-FIN-004, RN-FIN-010). It is never
 * deleted: a reversal marks the whole payment, which then no longer counts
 * (RN-FIN-014, RN-FIN-021).
 */
final readonly class Payment
{
    public function __construct(
        public Uuid $id,
        public Money $amount,
        public DateTimeImmutable $paidOn,
        public PaymentMethod $method,
        public Uuid $recordedBy,
        public DateTimeImmutable $recordedAt,
        public ?PaymentReversal $reversal = null,
    ) {}

    public function isReversed(): bool
    {
        return $this->reversal !== null;
    }

    public function reversed(PaymentReversal $reversal): self
    {
        return new self($this->id, $this->amount, $this->paidOn, $this->method, $this->recordedBy, $this->recordedAt, $reversal);
    }
}
