<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** A plan as the backoffice sees it: its current version and how many accounts it has, in any version. */
final readonly class PlanRecord
{
    public function __construct(
        public Uuid $planId,
        public PlanData $plan,
        public bool $active,
        public int $currentVersion,
        public int $accounts,
        /** For the optimistic lock of the changes. */
        public int $version,
    ) {}
}
