<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

/** A plan as the operator types it (RN-ASS-002). A null limit is unlimited; a null price is missing. */
final readonly class PlanData
{
    public function __construct(
        public string $name,
        public string $description,
        public ?int $priceCents,
        /** monthly or yearly */
        public string $billingPeriod,
        public ?int $maxProfessionals,
        public ?int $maxUsers,
        public ?int $maxExamStorageGb,
        public bool $visibleOnSite,
    ) {}
}
