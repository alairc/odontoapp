<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\PlanChange;

use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Plan\BillingPeriod;

/** The plan as the titular saw it when asking: the version, never changed (RN-ASS-005), with its name and price. */
final readonly class RequestedPlan
{
    public function __construct(
        public Uuid $planId,
        public int $version,
        public string $name,
        public Money $price,
        public BillingPeriod $period,
    ) {}
}
