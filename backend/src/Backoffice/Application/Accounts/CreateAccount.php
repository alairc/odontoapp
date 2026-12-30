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
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;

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
        private AccountMembers $members,
        private AccountSubscriptions $subscriptions,
        private AccountAudit $audit,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED, EMAIL_IN_USE or CLINIC_DOCUMENT_IN_USE
     */
    public function handle(ContractorData $contractor, ProfileData $profile, TitularData $titular, string $planId, string $ip): CreatedAccount
    {
        $operator = $this->operators->operatorId();

        $violations = new Violations;
        $violations->collectAll(fn () => $this->members->checkTitular($titular));
        $plan = $violations->collectAll(fn (): Uuid => $this->subscriptions->checkPlan($planId));
        $violations->throwIfAny();

        /** @var Uuid $plan */
        $clinicId = $this->accounts->register($contractor, $profile);
        $this->audit->record('backoffice.account_created', $operator, $ip, $clinicId, metadata: ['contractor_type' => $contractor->type]);
        $planFailure = $this->startSubscription($clinicId, $plan, $operator, $ip);

        try {
            $emailed = $this->members->inviteTitular($clinicId, $titular);
        } catch (DomainException $failure) {
            return new CreatedAccount($clinicId, $failure, $planFailure);
        }

        $this->audit->record('backoffice.titular_invited', $operator, $ip, $clinicId);

        return new CreatedAccount($clinicId, planFailure: $planFailure, emailed: $emailed);
    }

    /** The plan was deactivated since the check: the account stays "sem plano", and the operator picks another. */
    private function startSubscription(Uuid $clinicId, Uuid $planId, Uuid $operator, string $ip): ?DomainException
    {
        try {
            $this->subscriptions->start($clinicId, $planId, $this->clock->now());
        } catch (DomainException $failure) {
            return $failure;
        }

        $this->audit->record('backoffice.account_plan_defined', $operator, $ip, $clinicId, metadata: ['plan_id' => $planId->value]);

        return null;
    }
}
