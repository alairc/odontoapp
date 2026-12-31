<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use DateTimeImmutable;
use OdontoApp\Clinics\Contracts\Accounts\AccountRecord;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountTitular;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituationRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscription;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountUsageRecord;

/** One line of the list of accounts (RN-BKO-021): registration data, titular, plan, situation and use. */
final readonly class AccountListItem
{
    public function __construct(
        public string $clinicId,
        public string $tradeName,
        public string $legalName,
        public string $contractorType,
        public string $document,
        public string $titularState,
        public ?string $titularName,
        public ?string $titularEmail,
        public int $usersCount,
        public DateTimeImmutable $registeredAt,
        /** Null: "sem plano" (RN-ASS-025). */
        public ?string $planName,
        public AccountSituationRecord $situation,
        /** Null: created after the last daily count. */
        public ?AccountUsageRecord $usage,
    ) {}

    public static function of(AccountRecord $account, AccountTitular $titular, ?AccountSubscription $subscription, AccountSituationRecord $situation, ?AccountUsageRecord $usage): self
    {
        return new self(
            $account->clinicId->value,
            $account->profile->tradeName,
            $account->contractor->legalName,
            $account->contractor->type,
            $account->contractor->document,
            $titular->state,
            $titular->name,
            $titular->email,
            $titular->usersCount,
            $account->registeredAt,
            $subscription?->planName,
            $situation,
            $usage,
        );
    }
}
