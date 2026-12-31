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
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituations;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountUsage;

/**
 * Lists and searches the accounts (RN-BKO-021, Q8), 25 a page, by trade name:
 *
 * - a term with "@" looks for the e-mail of the titular, or of the pending
 *   invitation of the titular (T-103);
 * - any other term looks in the trade name and the legal name (any part, case
 *   ignored) and in the document (the digits typed, from the start).
 *
 * A situation narrows the search. It comes from the dates, so it is decided for
 * the accounts first (ADR-0013 §3).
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
        private AccountUsage $usage,
        private OperatorGate $operators,
    ) {}

    /**
     * @param  string|null  $situation  a constant of AccountSituationRecord; null for every one
     *
     * @throws DomainException OPERATOR_REQUIRED
     */
    public function handle(string $term, int $page, ?string $situation = null): AccountList
    {
        $this->operators->operatorId();

        $term = trim($term);
        $page = max(1, $page);

        $byEmail = str_contains($term, '@');
        $only = $byEmail ? $this->members->clinicsByTitularEmail($term) : null;

        if ($situation !== null) {
            $only = $this->inSituation($only ?? $this->accounts->ids(), $situation);
        }

        $found = $this->accounts->search($byEmail ? '' : $term, $only, $page, self::PER_PAGE);

        $clinicIds = array_map(static fn (AccountRecord $account) => $account->clinicId, $found->accounts);
        $titulars = $this->members->titulars($clinicIds);
        $subscriptions = $this->subscriptions->of($clinicIds);
        $situations = $this->situations->of($clinicIds);
        $usage = $this->usage->of($clinicIds);

        $items = array_map(
            static fn (AccountRecord $account): AccountListItem => AccountListItem::of(
                $account,
                $titulars[$account->clinicId->value] ?? new AccountTitular($account->clinicId, 0, AccountTitular::NONE),
                $subscriptions[$account->clinicId->value] ?? null,
                $situations[$account->clinicId->value],
                $usage[$account->clinicId->value] ?? null,
            ),
            $found->accounts,
        );

        return new AccountList($items, $found->total, $page, self::PER_PAGE);
    }

    /**
     * @param  list<Uuid>  $clinicIds
     * @return list<Uuid>
     */
    private function inSituation(array $clinicIds, string $situation): array
    {
        $situations = $this->situations->of($clinicIds);

        return array_values(array_filter($clinicIds, static fn (Uuid $id): bool => $situations[$id->value]->state === $situation));
    }
}
