<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Accounts;

/**
 * The accounts of the current clinic for the list (RN-FIN-023), removed
 * patients' left out (RN-PAC-030): one page, how many there are in each
 * situation with the other filters, and the totals of what passes all of
 * them; with a period of payments, also what was received in it (D-052).
 *
 * @phpstan-type AccountRow array{plan_id: string, patient_id: string, number: string, responsible_id: string, price_table_id: string, approved_on: string, total_cents: int, paid_cents: int, open_cents: int, overdue_cents: int, received_cents: int, next_due_date: string|null, installments_count: int, paid_installments: int}
 * @phpstan-type SituationCounts array{all: int, open: int, settled: int, overdue: int}
 * @phpstan-type AccountTotals array{count: int, total_cents: int, paid_cents: int, open_cents: int, overdue_cents: int, received_cents: int}
 */
interface AccountsList
{
    /**
     * @return array{rows: list<AccountRow>, counts: SituationCounts, totals: AccountTotals}
     */
    public function find(AccountCriteria $criteria): array;
}
