<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Plans;

use OdontoApp\Subscriptions\Contracts\Accounts\PlanRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanVersionRecord;

/** A plan on its page: the plan and every version, the newest first (RN-ASS-005). */
final readonly class PlanDetails
{
    /**
     * @param  list<PlanVersionRecord>  $versions
     */
    public function __construct(
        public PlanRecord $record,
        public array $versions,
    ) {}
}
