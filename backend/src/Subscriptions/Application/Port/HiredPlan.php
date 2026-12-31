<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\Port;

/** A version of the plan the clinic hired, as the titular reads it (RN-ASS-072). */
final readonly class HiredPlan
{
    public function __construct(
        public string $name,
        public int $priceCents,
        public string $billingPeriod,
    ) {}
}
