<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use DateTimeImmutable;

/** One version of a plan (RN-ASS-005) and how many accounts are still in it. */
final readonly class PlanVersionRecord
{
    public function __construct(
        public int $number,
        public int $priceCents,
        public string $billingPeriod,
        public ?int $maxProfessionals,
        public ?int $maxUsers,
        public ?int $maxExamStorageGb,
        public DateTimeImmutable $createdAt,
        public int $accounts,
    ) {}
}
