<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Plans;

use OdontoApp\Backoffice\Application\Accounts\AccountAudit;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanChanges;

/** Confirms the plan a clinic asked for (RN-ASS-070, RN-BKO-019). */
#[RequiresOperator]
final readonly class ConfirmAccountPlanChange
{
    public function __construct(
        private PlanChanges $changes,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, CLINIC_NOT_FOUND, PLAN_CHANGE_NOT_FOUND, PLAN_CHANGE_NOT_OPEN or SUBSCRIPTION_PLAN_UNAVAILABLE
     */
    public function handle(Uuid $clinicId, Uuid $requestId, string $ip): void
    {
        $operator = $this->operators->operatorId();
        $this->changes->confirm($clinicId, $requestId);
        $this->audit->record('backoffice.plan_change_confirmed', $operator, $ip, $clinicId, metadata: ['request_id' => $requestId->value]);
    }
}
