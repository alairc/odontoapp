<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Contracts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The totals of the accounts of the current clinic for the dashboard
 * (RN-REL-001, RN-REL-004, ADR-0018), read only, in cents. Days are "Y-m-d" in
 * the clinic, both ends included. With a responsible, only the plans they
 * answer for (RN-REL-003).
 */
interface FinancialNumbers
{
    /**
     * What was paid in the period, reversed payments left out, plans cancelled
     * later and removed patients included. It may pass the total of the list of
     * accounts, which shows neither (RN-REL-004).
     */
    public function receivedCents(string $from, string $to, ?Uuid $responsibleId = null): int;

    /** What is still to pay of the installments due in the period, as in the list of accounts (RN-FIN-023). */
    public function dueCents(string $from, string $to, ?Uuid $responsibleId = null): int;

    /**
     * What is overdue on the day (RN-FIN-020), as in the list of accounts, in
     * how many installments and of how many patients.
     *
     * @return array{cents: int, installments: int, patients: int}
     */
    public function overdue(string $today, ?Uuid $responsibleId = null): array;
}
