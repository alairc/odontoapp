<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituations;

/** Suspends an account, with a reason (RN-BKO-023): its users lose the access on their next request. */
#[RequiresOperator]
final readonly class SuspendAccount
{
    public function __construct(
        private AccountSituations $situations,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, CLINIC_NOT_FOUND or ACCOUNT_ALREADY_SUSPENDED
     */
    public function handle(Uuid $clinicId, string $reason, string $ip): void
    {
        $operator = $this->operators->operatorId();
        $reason = AuditReason::required($reason);

        $this->situations->suspend($clinicId, $reason);
        $this->audit->record('backoffice.account_suspended', $operator, $ip, $clinicId, $reason);
    }
}
