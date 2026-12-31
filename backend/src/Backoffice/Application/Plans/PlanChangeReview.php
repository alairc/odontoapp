<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Plans;

use OdontoApp\Subscriptions\Contracts\Accounts\ExceededLimit;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanChangeRecord;

/** What the operator reads before confirming a change of plans (RN-ASS-011, RN-ASS-071). */
final readonly class PlanChangeReview
{
    /**
     * @param  list<ExceededLimit>  $exceeded  the use above the limits of the plan asked for
     */
    public function __construct(
        public PlanChangeRecord $request,
        public array $exceeded,
    ) {}
}
