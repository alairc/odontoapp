<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Plans;

use OdontoApp\Backoffice\Application\Accounts\AccountAudit;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanData;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;

/** Edits a plan, audited with the version it is left in (RN-BKO-019, RN-ASS-005, RN-BKO-016). */
#[RequiresOperator(stepUp: true)]
final readonly class UpdateSubscriptionPlan
{
    public function __construct(
        private SubscriptionPlans $plans,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED, VALIDATION_FAILED, SUBSCRIPTION_PLAN_NOT_FOUND or VERSION_CONFLICT
     */
    public function handle(Uuid $planId, PlanData $plan, int $expectedVersion, string $ip): void
    {
        $operator = $this->operators->operatorId(stepUp: true);

        $current = $this->plans->update($planId, $plan, $expectedVersion);
        $this->audit->record('backoffice.plan_updated', $operator, $ip, null, metadata: ['plan_id' => $planId->value, 'plan_version' => $current, 'price_cents' => $plan->priceCents]);
    }
}
