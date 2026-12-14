<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Contracts\Accounts;

/** One page of a search of accounts, with the total that matched (RN-BKO-021). */
final readonly class AccountPage
{
    /**
     * @param  list<AccountRecord>  $accounts
     */
    public function __construct(
        public array $accounts,
        public int $total,
    ) {}
}
