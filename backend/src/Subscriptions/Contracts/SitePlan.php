<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** A plan on the site (RN-ASS-003). A null limit is unlimited. */
final readonly class SitePlan
{
    public function __construct(
        public Uuid $planId,
        public string $name,
        public string $description,
        public int $priceCents,
        public string $billingPeriod,
        public ?int $maxProfessionals,
        public ?int $maxUsers,
        public ?int $maxExamStorageGb,
        public int $version,
    ) {}
}
