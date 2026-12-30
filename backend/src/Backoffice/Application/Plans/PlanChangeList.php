<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Plans;

use OdontoApp\Subscriptions\Contracts\Accounts\PlanChangeRecord;

/** One page of the requests to change plans, with the names of their accounts. */
final readonly class PlanChangeList
{
    /**
     * @param  list<PlanChangeRecord>  $requests
     * @param  array<string, string>  $accountNames  trade name by clinic_id
     */
    public function __construct(
        public array $requests,
        public array $accountNames,
        public int $total,
        public int $page,
        public int $perPage,
    ) {}
}
