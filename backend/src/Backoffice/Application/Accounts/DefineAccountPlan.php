<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;

/**
 * Gives a plan to an account that is "sem plano" (RN-ASS-025): one older than
 * the plans. Its 60 days count from its registration (RN-ASS-040).
 */
#[RequiresOperator]
final readonly class DefineAccountPlan
{
    public function __construct(
        private ClinicAccounts $accounts,
        private AccountSubscriptions $subscriptions,
        private AccountAudit $audit,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED on plan_id, CLINIC_NOT_FOUND,
     *                         SUBSCRIPTION_PLAN_UNAVAILABLE or SUBSCRIPTION_ALREADY_EXISTS
     */
    public function handle(Uuid $clinicId, string $planId, string $ip): void
    {
        $operator = $this->operators->operatorId();
        $plan = $this->subscriptions->checkPlan($planId);
        $account = $this->accounts->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');

        $this->subscriptions->start($clinicId, $plan, $account->registeredAt);
        $this->audit->record('backoffice.account_plan_defined', $operator, $ip, $clinicId, metadata: ['plan_id' => $plan->value]);
    }
}
