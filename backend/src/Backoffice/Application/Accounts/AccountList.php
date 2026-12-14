<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

/** One page of the list of accounts (RN-BKO-021). */
final readonly class AccountList
{
    /**
     * @param  list<AccountListItem>  $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $perPage,
    ) {}
}
