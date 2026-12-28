<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Contracts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The payments the current clinic received in a period, for their report
 * (RN-REL-004, RN-REL-024, ADR-0018), read only: reversed ones left out, of
 * plans cancelled later and of removed patients included.
 *
 * @phpstan-type ReceivedPayment array{payment_id: string, paid_on: string, amount_cents: int, payment_method: string, patient_id: string, plan_id: string, plan_number: string, installment_number: int, responsible_id: string}
 * @phpstan-type ReceivedByMethod array{payment_method: string, payments: int, cents: int}
 * @phpstan-type ReceivedByResponsible array{responsible_id: string, payments: int, cents: int}
 */
interface ReceivedPayments
{
    /**
     * By day of the payment, "Y-m-d" and both ends included, the first day
     * first; the summaries are of every payment, the largest sum first.
     *
     * @param  string|null  $paymentMethod  a key of InstallmentSchedules::PAYMENT_METHOD_LABELS
     * @return array{rows: list<ReceivedPayment>, by_method: list<ReceivedByMethod>, by_responsible: list<ReceivedByResponsible>}
     */
    public function between(string $from, string $to, ?string $paymentMethod, ?Uuid $responsibleId, int $limit, int $offset): array;
}
