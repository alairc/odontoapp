<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Plans;

use OdontoApp\Backoffice\Application\Accounts\AccountAudit;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;

/** Deactivates a plan or makes it active again, audited (RN-ASS-006, RN-BKO-019, RN-BKO-016). */
#[RequiresOperator(stepUp: true)]
final readonly class ChangeSubscriptionPlanAvailability
{
    public function __construct(
        private SubscriptionPlans $plans,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED, SUBSCRIPTION_PLAN_NOT_FOUND or SUBSCRIPTION_PLAN_UNCHANGED
     */
    public function handle(Uuid $planId, bool $active, string $ip): void
    {
        $operator = $this->operators->operatorId(stepUp: true);

        $this->plans->changeAvailability($planId, $active);
        $this->audit->record($active ? 'backoffice.plan_activated' : 'backoffice.plan_deactivated', $operator, $ip, null, metadata: ['plan_id' => $planId->value]);
    }
}
