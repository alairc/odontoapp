<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use DateTimeZone;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMembers;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountTitular;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituations;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountUsage;

/** One account, with its titular, users, plan and situation (RN-BKO-021 to RN-BKO-023, RN-ASS-025). */
#[RequiresOperator]
final readonly class GetAccount
{
    public function __construct(
        private ClinicAccounts $accounts,
        private AccountMembers $members,
        private AccountSubscriptions $subscriptions,
        private AccountSituations $situations,
        private AccountUsage $usage,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED or CLINIC_NOT_FOUND
     */
    public function handle(Uuid $clinicId): AccountDetails
    {
        $this->operators->operatorId();

        $account = $this->accounts->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');

        $titular = $this->members->titulars([$clinicId])[$clinicId->value]
            ?? new AccountTitular($clinicId, 0, AccountTitular::NONE);

        $subscription = $this->subscriptions->of([$clinicId])[$clinicId->value] ?? null;
        $today = $this->clock->inTimeZone(new DateTimeZone($account->profile->timeZone ?? Clock::DEFAULT_TIME_ZONE))->today();

        return new AccountDetails($account, $titular, $this->members->members($clinicId), $subscription, $subscription?->inTrialOn($today) ?? false, $this->situations->find($clinicId), $this->usage->of([$clinicId])[$clinicId->value] ?? null);
    }
}
