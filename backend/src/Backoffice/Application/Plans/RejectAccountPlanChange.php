<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Plans;

use OdontoApp\Backoffice\Application\Accounts\AccountAudit;
use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanChanges;

/** Refuses the plan a clinic asked for, with an internal reason (RN-ASS-070, RN-BKO-019). */
#[RequiresOperator]
final readonly class RejectAccountPlanChange
{
    public function __construct(
        private PlanChanges $changes,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, CLINIC_NOT_FOUND, PLAN_CHANGE_NOT_FOUND or PLAN_CHANGE_NOT_OPEN
     */
    public function handle(Uuid $clinicId, Uuid $requestId, string $reason, string $ip): void
    {
        $operator = $this->operators->operatorId();
        $reason = AuditReason::required($reason);
        $this->changes->reject($clinicId, $requestId, $reason);
        $this->audit->record('backoffice.plan_change_rejected', $operator, $ip, $clinicId, $reason, ['request_id' => $requestId->value]);
    }
}
