<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Subscriptions\Domain\Plan\BillingPeriod;

/**
 * What an account hires (RN-ASS-005): price, period and limits. Changing any of
 * them makes a new version of the plan. A price of zero is a courtesy, without
 * invoices (RN-ASS-002).
 */
final readonly class PlanTerms
{
    public function __construct(
        public Money $price,
        public BillingPeriod $period,
        public PlanLimits $limits,
    ) {
        if ($price->isNegative()) {
            throw DomainException::businessRule('PLAN_PRICE_INVALID', 'Informe o preço em reais, por exemplo 199,90.');
        }
    }

    public function isFree(): bool
    {
        return $this->price->isZero();
    }

    public function equals(self $other): bool
    {
        return $this->price->equals($other->price)
            && $this->period === $other->period
            && $this->limits->equals($other->limits);
    }
}
