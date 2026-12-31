<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Signups;

use OdontoApp\Backoffice\Application\Accounts\AccountAudit;
use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\Signups;

/** Refuses a sign-up of the site with an internal reason (RN-ASS-032, RN-ASS-034). The audit names the request, never the person. */
#[RequiresOperator]
final readonly class RejectSignup
{
    public function __construct(
        private Signups $signups,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, SIGNUP_NOT_FOUND or SIGNUP_EXPIRED
     */
    public function handle(Uuid $signupId, string $reason, string $ip): void
    {
        $operator = $this->operators->operatorId();
        $reason = AuditReason::required($reason);

        $this->signups->reject($signupId, $reason);
        $this->audit->record('backoffice.signup_rejected', $operator, $ip, null, $reason, ['signup_id' => $signupId->value]);
    }
}
