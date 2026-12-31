<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Signups;

use OdontoApp\Backoffice\Application\Accounts\AccountAudit;
use OdontoApp\Backoffice\Application\Accounts\AccountOpening;
use OdontoApp\Backoffice\Application\Accounts\CreatedAccount;
use OdontoApp\Backoffice\Application\Port\BackofficeTransaction;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Clinics\Contracts\Accounts\ContractorData;
use OdontoApp\Clinics\Contracts\Accounts\ProfileData;
use OdontoApp\IdentityAccess\Contracts\Accounts\TitularData;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\Signups;

/**
 * Approves a sign-up of the site with the final plan, the asked one or another
 * (RN-ASS-031, RN-ASS-034). The account and the decision are one transaction:
 * a request never stays pending with an account made from it, nor the opposite.
 */
#[RequiresOperator]
final readonly class ApproveSignup
{
    public function __construct(
        private Signups $signups,
        private ClinicAccounts $accounts,
        private AccountOpening $opening,
        private BackofficeTransaction $transaction,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, SIGNUP_NOT_FOUND, SIGNUP_EXPIRED, VALIDATION_FAILED, EMAIL_IN_USE or CLINIC_DOCUMENT_IN_USE
     */
    public function handle(Uuid $signupId, string $planId, TitularProfile $profile, string $ip): CreatedAccount
    {
        $operator = $this->operators->operatorId();
        $signup = $this->signups->findPending($signupId)
            ?? throw DomainException::notFound('SIGNUP_NOT_FOUND', 'Cadastro não encontrado ou já decidido.');

        $titular = new TitularData($signup->titularEmail, $signup->titularName, $profile->kind, $profile->agendaColor, $profile->croNumber, $profile->croState);
        $plan = $this->opening->check($titular, $planId);

        $clinicId = $this->transaction->run(function () use ($signup): Uuid {
            $clinicId = $this->accounts->register(
                new ContractorData($signup->contractorType, $signup->legalName, $signup->document, $signup->municipalRegistration),
                new ProfileData($signup->tradeName, $signup->commercialPhone, $signup->fiscalAddress, $signup->commercialAddress, $signup->invoiceEmail, $signup->timeZone),
            );
            $this->signups->approve($signup->signupId, $clinicId);

            return $clinicId;
        });
        $this->audit->record('backoffice.signup_approved', $operator, $ip, $clinicId, metadata: ['signup_id' => $signupId->value, 'plan_id' => $plan->value]);

        return $this->opening->finish($clinicId, $titular, $plan, $operator, $ip, fromSite: true);
    }
}
