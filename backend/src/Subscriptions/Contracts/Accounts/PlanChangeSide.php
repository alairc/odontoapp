<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

/** One side of a change of plans: the one the account had or the one asked for. A null limit is unlimited. */
final readonly class PlanChangeSide
{
    public function __construct(
        public string $planName,
        public int $planVersion,
        public int $priceCents,
        public string $billingPeriod,
        public ?int $maxProfessionals,
        public ?int $maxUsers,
        public ?int $maxExamStorageGb,
    ) {}
}
