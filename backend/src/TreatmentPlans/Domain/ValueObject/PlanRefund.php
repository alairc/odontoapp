<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\ValueObject;

use DateTimeImmutable;
use InvalidArgumentException;
use OdontoApp\Shared\Domain\ValueObject\Money;

/**
 * How what was paid splits when an approved plan is cancelled (RN-PLA-041):
 * the refund, with its day and method, and the retention, with its reason.
 * Either may be zero; a zero refund has no day nor method, and a zero
 * retention has no reason.
 */
final readonly class PlanRefund
{
    public function __construct(
        public Money $refund,
        public ?DateTimeImmutable $refundedOn,
        public ?string $method,
        public Money $retained,
        public ?PlanText $retentionReason,
    ) {
        if ($refund->isNegative() || $retained->isNegative()) {
            throw new InvalidArgumentException('Refund and retention are never negative.');
        }

        if ($refund->isPositive() !== ($refundedOn !== null && $method !== null) || ($refund->isZero() && ($refundedOn !== null || $method !== null))) {
            throw new InvalidArgumentException('A refund has its day and method, and only a refund has them.');
        }

        if ($retained->isPositive() !== ($retentionReason !== null)) {
            throw new InvalidArgumentException('A retention has its reason, and only a retention has one.');
        }
    }

    /** Refund plus retention: what had been paid. */
    public function paid(): Money
    {
        return $this->refund->add($this->retained);
    }
}
