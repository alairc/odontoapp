<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use DateTimeImmutable;
use OdontoApp\Clinics\Contracts\Accounts\AccountRecord;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountTitular;

/** One line of the list of accounts (RN-BKO-021): registration data, titular and number of users. */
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
    ) {}

    public static function of(AccountRecord $account, AccountTitular $titular): self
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
        );
    }
}
