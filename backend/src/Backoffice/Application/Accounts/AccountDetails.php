<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\Clinics\Contracts\Accounts\AccountRecord;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMember;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountTitular;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituationRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscription;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountUsageRecord;

/** An account in the backoffice: registration data, titular, users and plan (RN-BKO-021, RN-BKO-022, RN-BKO-025, RN-ASS-025). */
final readonly class AccountDetails
{
    /**
     * @param  list<AccountMember>  $members  the titular first, then by name
     * @param  AccountSubscription|null  $subscription  null: "sem plano", an account older than the plans (RN-ASS-025)
     * @param  bool  $inTrial  today, in the calendar of the clinic: only then the trial can be extended (RN-ASS-043)
     * @param  AccountUsageRecord|null  $usage  null: created after the last daily count
     */
    public function __construct(
        public AccountRecord $account,
        public AccountTitular $titular,
        public array $members,
        public ?AccountSubscription $subscription,
        public bool $inTrial,
        public AccountSituationRecord $situation,
        public ?AccountUsageRecord $usage,
    ) {}

    public function isSuspended(): bool
    {
        return $this->situation->suspendedAt !== null;
    }

    /** "Reenviar convite" shows only while there is no titular (Q6). */
    public function canInviteTitular(): bool
    {
        return $this->titular->state !== AccountTitular::ACTIVE;
    }

    /** "Trocar titular" needs a titular and another user to take the place (RN-BKO-025). */
    public function canChangeTitular(): bool
    {
        return $this->titular->state === AccountTitular::ACTIVE && count($this->members) > 1;
    }
}
