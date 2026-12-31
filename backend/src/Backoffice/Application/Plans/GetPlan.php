<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Plans;

use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;

/** One plan with its versions (RN-BKO-019, RN-ASS-005). */
#[RequiresOperator]
final readonly class GetPlan
{
    public function __construct(
        private SubscriptionPlans $plans,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED or SUBSCRIPTION_PLAN_NOT_FOUND
     */
    public function handle(Uuid $planId): PlanDetails
    {
        $this->operators->operatorId();

        $plan = $this->plans->find($planId)
            ?? throw DomainException::notFound('SUBSCRIPTION_PLAN_NOT_FOUND', 'Plano não encontrado.');

        return new PlanDetails($plan, $this->plans->versions($planId));
    }
}
