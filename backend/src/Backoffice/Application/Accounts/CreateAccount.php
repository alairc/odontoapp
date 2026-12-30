<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Clinics\Contracts\Accounts\ContractorData;
use OdontoApp\Clinics\Contracts\Accounts\ProfileData;
use OdontoApp\IdentityAccess\Contracts\Accounts\TitularData;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * Creates an account in the backoffice (RN-BKO-020): the clinic with its
 * contractor and profile, its plan with 60 days of trial (RN-ASS-025), then the
 * invitation of the titular (RN-IAM-010).
 *
 * The titular and the plan are checked first, so a broken e-mail does not leave
 * an account behind. The writes are one transaction per module and tenant
 * (T-039): when the plan or the invitation fails after the account was saved,
 * the account stays, "sem plano" or without titular, and the result says why (Q4).
 */
#[RequiresOperator]
final readonly class CreateAccount
{
    public function __construct(
        private ClinicAccounts $accounts,
        private AccountOpening $opening,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED, EMAIL_IN_USE or CLINIC_DOCUMENT_IN_USE
     */
    public function handle(ContractorData $contractor, ProfileData $profile, TitularData $titular, string $planId, string $ip): CreatedAccount
    {
        $operator = $this->operators->operatorId();

        $plan = $this->opening->check($titular, $planId);

        $clinicId = $this->accounts->register($contractor, $profile);
        $this->audit->record('backoffice.account_created', $operator, $ip, $clinicId, metadata: ['contractor_type' => $contractor->type]);

        return $this->opening->finish($clinicId, $titular, $plan, $operator, $ip);
    }
}
