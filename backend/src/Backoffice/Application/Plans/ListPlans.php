<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Plans;

use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;

/** Every plan, the active ones first (RN-BKO-019). */
#[RequiresOperator]
final readonly class ListPlans
{
    public function __construct(
        private SubscriptionPlans $plans,
        private OperatorGate $operators,
    ) {}

    /**
     * @return list<PlanRecord>
     *
     * @throws DomainException OPERATOR_REQUIRED
     */
    public function handle(): array
    {
        $this->operators->operatorId();

        return $this->plans->all();
    }
}
