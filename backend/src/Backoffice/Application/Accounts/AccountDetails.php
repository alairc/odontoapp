<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\Clinics\Contracts\Accounts\AccountRecord;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMember;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountTitular;

/** An account in the backoffice: registration data, titular and users (RN-BKO-021, RN-BKO-022, RN-BKO-025). */
final readonly class AccountDetails
{
    /**
     * @param  list<AccountMember>  $members  the titular first, then by name
     */
    public function __construct(
        public AccountRecord $account,
        public AccountTitular $titular,
        public array $members,
    ) {}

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
