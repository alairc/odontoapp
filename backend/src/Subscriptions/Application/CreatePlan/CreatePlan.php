<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\CreatePlan;

use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanData;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlan;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlanRepository;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanDefinition;

/**
 * A new plan (RN-ASS-001, RN-ASS-002): only an operator, with a fresh second
 * factor (RN-BKO-016). Plans have no account, so the audit is the backoffice's.
 */
#[RequiresOperator(stepUp: true)]
final readonly class CreatePlan
{
    public function __construct(
        private SubscriptionPlanRepository $plans,
        private TransactionManager $transactions,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED or VALIDATION_FAILED
     */
    public function handle(PlanData $data): Uuid
    {
        $this->operators->operatorId(stepUp: true);

        $definition = PlanDefinition::fromInput($data->name, $data->description, $data->priceCents, $data->billingPeriod, $data->maxProfessionals, $data->maxUsers, $data->maxExamStorageGb, $data->visibleOnSite);
        $plan = SubscriptionPlan::create(Uuid::generate($this->clock), $definition, $this->clock->now());

        $this->transactions->transactional(fn () => $this->plans->save($plan));

        return $plan->id();
    }
}
