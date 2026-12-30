<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Plan;

use DateTimeImmutable;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanTerms;

/** The terms of a plan from a moment on (RN-ASS-005). It never changes. */
final readonly class PlanVersion
{
    public function __construct(
        public int $number,
        public PlanTerms $terms,
        public DateTimeImmutable $createdAt,
    ) {}
}
