<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\Clinics\Contracts\Accounts\AccountRecord;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMembers;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountTitular;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituations;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;

/**
 * Lists and searches the accounts (RN-BKO-021, Q8), 25 a page, by trade name:
 *
 * - a term with "@" looks for the e-mail of the titular, or of the pending
 *   invitation of the titular (T-103);
 * - any other term looks in the trade name and the legal name (any part, case
 *   ignored) and in the document (the digits typed, from the start).
 */
#[RequiresOperator]
final readonly class ListAccounts
{
    public const int PER_PAGE = 25;

    public function __construct(
        private ClinicAccounts $accounts,
        private AccountMembers $members,
        private AccountSubscriptions $subscriptions,
        private AccountSituations $situations,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED
     */
    public function handle(string $term, int $page): AccountList
    {
        $this->operators->operatorId();

        $term = trim($term);
        $page = max(1, $page);

        $found = str_contains($term, '@')
            ? $this->accounts->search('', $this->members->clinicsByTitularEmail($term), $page, self::PER_PAGE)
            : $this->accounts->search($term, null, $page, self::PER_PAGE);

        $clinicIds = array_map(static fn (AccountRecord $account) => $account->clinicId, $found->accounts);
        $titulars = $this->members->titulars($clinicIds);
        $subscriptions = $this->subscriptions->of($clinicIds);
        $situations = $this->situations->of($clinicIds);

        $items = array_map(
            static fn (AccountRecord $account): AccountListItem => AccountListItem::of(
                $account,
                $titulars[$account->clinicId->value] ?? new AccountTitular($account->clinicId, 0, AccountTitular::NONE),
                $subscriptions[$account->clinicId->value] ?? null,
                $situations[$account->clinicId->value],
            ),
            $found->accounts,
        );

        return new AccountList($items, $found->total, $page, self::PER_PAGE);
    }
}
