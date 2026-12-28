<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Contracts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The accounts of the current clinic with overdue installments (RN-FIN-020),
 * for the report of who owes (RN-REL-020, ADR-0018), read only. Cancelled
 * plans and removed patients are left out, as in the list of accounts.
 *
 * @phpstan-type OverdueInstallment array{number: int, due_date: string, days_overdue: int, balance_cents: int, payment_method: string}
 * @phpstan-type OverduePlan array{plan_id: string, plan_number: string, patient_id: string, responsible_id: string, price_table_id: string, overdue_cents: int, days_overdue: int, patient_overdue_cents: int, installments: list<OverdueInstallment>}
 * @phpstan-type OverdueTotals array{cents: int, installments: int, plans: int, patients: int}
 */
interface OverdueAccounts
{
    /**
     * One line per plan, the plans of a patient together; the patient with the
     * oldest installment first, and so inside each patient. The period, "Y-m-d"
     * and both ends included, only narrows the overdue installments. Totals
     * are of every line, not of the ones returned.
     *
     * @return array{rows: list<OverduePlan>, totals: OverdueTotals}
     */
    public function overdueOn(string $today, ?string $dueFrom, ?string $dueTo, ?Uuid $responsibleId, ?Uuid $priceTableId, int $limit, int $offset): array;
}
