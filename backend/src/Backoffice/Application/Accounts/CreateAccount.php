<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Clinics\Contracts\Accounts\ContractorData;
use OdontoApp\Clinics\Contracts\Accounts\ProfileData;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMembers;
use OdontoApp\IdentityAccess\Contracts\Accounts\TitularData;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * Creates an account in the backoffice (RN-BKO-020): the clinic with its
 * contractor and profile, then the invitation of the titular (RN-IAM-010).
 *
 * The titular is checked first, so a broken e-mail does not leave an account
 * behind. The two writes are two transactions, one per module and tenant
 * (T-039): when the invitation fails after the account was saved, the account
 * stays, without titular, and the result says why (Q4).
 */
#[RequiresOperator]
final readonly class CreateAccount
{
    public function __construct(
        private ClinicAccounts $accounts,
        private AccountMembers $members,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED, EMAIL_IN_USE or CLINIC_DOCUMENT_IN_USE
     */
    public function handle(ContractorData $contractor, ProfileData $profile, TitularData $titular, string $ip): CreatedAccount
    {
        $operator = $this->operators->operatorId();

        $this->members->checkTitular($titular);
        $clinicId = $this->accounts->register($contractor, $profile);
        $this->audit->record('backoffice.account_created', $operator, $ip, $clinicId, metadata: ['contractor_type' => $contractor->type]);

        try {
            $emailed = $this->members->inviteTitular($clinicId, $titular);
        } catch (DomainException $failure) {
            return new CreatedAccount($clinicId, $failure);
        }

        $this->audit->record('backoffice.titular_invited', $operator, $ip, $clinicId);

        return new CreatedAccount($clinicId, emailed: $emailed);
    }
}
