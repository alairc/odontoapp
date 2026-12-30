<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

/** One page of the requests to change plans, with the total that matched. */
final readonly class PlanChangePage
{
    /**
     * @param  list<PlanChangeRecord>  $requests
     */
    public function __construct(
        public array $requests,
        public int $total,
    ) {}
}
