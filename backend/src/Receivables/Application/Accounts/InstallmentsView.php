<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Accounts;

use DateTimeImmutable;
use OdontoApp\Receivables\Domain\Accounts\Installment;
use OdontoApp\Receivables\Domain\Accounts\Payment;
use OdontoApp\Receivables\Domain\Accounts\PlanAccount;

/**
 * The installments of a plan as the API shows them (PRD-006 §3): value, due
 * date, expected method, what was paid and the balance (RN-FIN-013), the
 * overdue mark (RN-FIN-020) and the payments; and the plan's open amount
 * (RN-FIN-021).
 *
 * @phpstan-type PaymentData array{id: string, amount_cents: int, paid_on: string, payment_method: string}
 * @phpstan-type InstallmentData array{id: string, number: int, amount_cents: int, due_date: string, payment_method: string, paid_cents: int, balance_cents: int, status: string, overdue: bool, invoice_issued: bool, payments: list<PaymentData>}
 * @phpstan-type AccountData array{plan_id: string, number: string, total_cents: int, paid_cents: int, open_cents: int, approved_on: string, installments: list<InstallmentData>}
 */
final class InstallmentsView
{
    /**
     * @return AccountData
     */
    public static function of(PlanAccount $account, DateTimeImmutable $today): array
    {
        return [
            'plan_id' => $account->id()->value,
            'number' => $account->planNumber(),
            'total_cents' => $account->total()->cents,
            'paid_cents' => $account->paid()->cents,
            'open_cents' => $account->openAmount()->cents,
            'approved_on' => $account->approvedOn()->format('Y-m-d'),
            'installments' => array_map(static fn (Installment $installment): array => [
                'id' => $installment->id->value,
                'number' => $installment->number,
                'amount_cents' => $installment->line->amount->cents,
                'due_date' => $installment->line->dueDate->format('Y-m-d'),
                'payment_method' => $installment->line->method->value,
                'paid_cents' => $installment->paid()->cents,
                'balance_cents' => $installment->balance()->cents,
                'status' => $installment->status()->value,
                'overdue' => $installment->isOverdue($today),
                'invoice_issued' => $installment->invoiceIssued,
                'payments' => array_map(static fn (Payment $payment): array => [
                    'id' => $payment->id->value,
                    'amount_cents' => $payment->amount->cents,
                    'paid_on' => $payment->paidOn->format('Y-m-d'),
                    'payment_method' => $payment->method->value,
                ], $installment->payments),
            ], $account->installments()),
        ];
    }
}
