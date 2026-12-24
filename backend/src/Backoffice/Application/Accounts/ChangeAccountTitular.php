<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMembers;
use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Makes another user of the account its titular (RN-BKO-025), with a reason
 * and a fresh second factor (RN-BKO-016). Both people get an e-mail.
 */
#[RequiresOperator(stepUp: true)]
final readonly class ChangeAccountTitular
{
    public function __construct(
        private AccountMembers $members,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, CLINIC_NOT_FOUND,
     *                         USER_NOT_FOUND, TITULAR_NOT_FOUND, TITULAR_UNCHANGED or VERSION_CONFLICT
     */
    public function handle(Uuid $clinicId, Uuid $newTitular, string $reason, string $ip): void
    {
        $operator = $this->operators->operatorId(stepUp: true);
        $reason = AuditReason::required($reason);

        $this->members->changeTitular($clinicId, $newTitular, $reason);
        $this->audit->record('backoffice.titular_changed', $operator, $ip, $clinicId, $reason, ['new_titular' => $newTitular->value]);
    }
}
