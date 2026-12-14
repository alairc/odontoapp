<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Clinics\Contracts\Accounts\ContractorData;
use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Changes the contractor of an account: type, legal name, document and
 * municipal registration (RN-BKO-022, RN-ASS-028), with a reason and a fresh
 * second factor (RN-BKO-016).
 */
#[RequiresOperator(stepUp: true)]
final readonly class ChangeAccountContractor
{
    public function __construct(
        private ClinicAccounts $accounts,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG,
     *                         VALIDATION_FAILED, CLINIC_NOT_FOUND, CLINIC_DOCUMENT_IN_USE or VERSION_CONFLICT
     */
    public function handle(Uuid $clinicId, ContractorData $contractor, string $reason, string $ip): void
    {
        $operator = $this->operators->operatorId(stepUp: true);
        $reason = AuditReason::required($reason);

        $this->accounts->changeContractor($clinicId, $contractor, $reason);
        $this->audit->record('backoffice.account_contractor_changed', $operator, $ip, $clinicId, $reason, ['contractor_type' => $contractor->type]);
    }
}
