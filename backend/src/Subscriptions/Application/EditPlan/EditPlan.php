<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\EditPlan;

use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanData;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlanRepository;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanDefinition;

/**
 * Edits a plan (RN-ASS-001). Another price, period or limit makes a new
 * version; the accounts stay in the one they hired (RN-ASS-005).
 */
#[RequiresOperator(stepUp: true)]
final readonly class EditPlan
{
    public function __construct(
        private SubscriptionPlanRepository $plans,
        private TransactionManager $transactions,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @return int the current version of the plan
     *
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED, VALIDATION_FAILED, SUBSCRIPTION_PLAN_NOT_FOUND or VERSION_CONFLICT
     */
    public function handle(Uuid $planId, PlanData $data, int $expectedVersion): int
    {
        $this->operators->operatorId(stepUp: true);

        $definition = PlanDefinition::fromInput($data->name, $data->description, $data->priceCents, $data->billingPeriod, $data->maxProfessionals, $data->maxUsers, $data->maxExamStorageGb, $data->visibleOnSite);

        return $this->transactions->transactional(function () use ($planId, $definition, $expectedVersion): int {
            $plan = $this->plans->get($planId);
            $plan->assertVersion($expectedVersion);
            $plan->edit($definition, $this->clock->now());
            $this->plans->save($plan);

            return $plan->current()->number;
        });
    }
}
