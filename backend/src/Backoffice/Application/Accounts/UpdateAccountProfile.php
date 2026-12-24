<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Clinics\Contracts\Accounts\ProfileData;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Edits the profile of an account: trade name, phone, addresses, invoice
 * e-mail and time zone (RN-BKO-022, RN-IAM-002). The logo waits for the files
 * (T-065).
 */
#[RequiresOperator]
final readonly class UpdateAccountProfile
{
    public function __construct(
        private ClinicAccounts $accounts,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED, CLINIC_NOT_FOUND or VERSION_CONFLICT
     */
    public function handle(Uuid $clinicId, ProfileData $profile, string $ip): void
    {
        $operator = $this->operators->operatorId();

        $this->accounts->updateProfile($clinicId, $profile);
        $this->audit->record('backoffice.account_profile_updated', $operator, $ip, $clinicId);
    }
}
