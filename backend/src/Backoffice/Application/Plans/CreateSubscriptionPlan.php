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

/** Creates a plan, audited (RN-BKO-019, RN-BKO-016). */
#[RequiresOperator(stepUp: true)]
final readonly class CreateSubscriptionPlan
{
    public function __construct(
        private SubscriptionPlans $plans,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED or VALIDATION_FAILED
     */
    public function handle(PlanData $plan, string $ip): Uuid
    {
        $operator = $this->operators->operatorId(stepUp: true);

        $planId = $this->plans->create($plan);
        $this->audit->record('backoffice.plan_created', $operator, $ip, null, metadata: ['plan_id' => $planId->value, 'price_cents' => $plan->priceCents]);

        return $planId;
    }
}
