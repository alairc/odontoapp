<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ChangePlanAvailability;

use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlanRepository;

/** Deactivates a plan, or makes it active again (RN-ASS-001, RN-ASS-006). A plan is never deleted. */
#[RequiresOperator(stepUp: true)]
final readonly class ChangePlanAvailability
{
    public function __construct(
        private SubscriptionPlanRepository $plans,
        private TransactionManager $transactions,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED, SUBSCRIPTION_PLAN_NOT_FOUND, SUBSCRIPTION_PLAN_UNCHANGED or VERSION_CONFLICT
     */
    public function handle(Uuid $planId, bool $active): void
    {
        $this->operators->operatorId(stepUp: true);

        $this->transactions->transactional(function () use ($planId, $active): void {
            $plan = $this->plans->get($planId);
            $plan->changeAvailability($active, $this->clock->now());
            $this->plans->save($plan);
        });
    }
}
