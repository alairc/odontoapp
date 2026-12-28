<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Accounts;

use DateTimeImmutable;
use DateTimeInterface;
use OdontoApp\Receivables\Domain\Accounts\Installment;
use OdontoApp\Receivables\Domain\Accounts\Payment;
use OdontoApp\Receivables\Domain\Accounts\PaymentMethod;
use OdontoApp\Receivables\Domain\Accounts\PlanAccount;

/**
 * The installments of a plan as the API shows them (PRD-006 §3): value, due
 * date, expected method, what was paid and the balance (RN-FIN-013), the
 * overdue mark (RN-FIN-020), the invoice mark (RN-FIN-012), the date to
 * suggest for a payment (RN-FIN-010, RN-FIN-011) and the payments, reversed
 * ones included (RN-FIN-014); and the plan's open amount and whether it is
 * settled (RN-FIN-021), or cancelled with the plan, with the refund and the
 * retention; the payments of a cancelled plan no longer change (RN-PLA-040,
 * RN-PLA-041).
 *
 * @phpstan-type ReversalData array{by: string, by_name: string|null, at: string, reason: string}
 * @phpstan-type PaymentData array{id: string, amount_cents: int, paid_on: string, payment_method: string, recorded_by: string, recorded_by_name: string|null, recorded_at: string, reversed: bool, reversal: ReversalData|null}
 * @phpstan-type InstallmentData array{id: string, number: int, amount_cents: int, due_date: string, payment_method: string, paid_cents: int, balance_cents: int, status: string, overdue: bool, invoice_issued: bool, suggested_paid_on: string, payments: list<PaymentData>}
 * @phpstan-type AccountData array{plan_id: string, patient_id: string, number: string, version: int, total_cents: int, paid_cents: int, open_cents: int, overdue_cents: int, settled: bool, cancellation: array{cancelled_on: string, refund_cents: int, retained_cents: int}|null, approved_on: string, may_manage_payments: bool, installments: list<InstallmentData>}
 */
final class InstallmentsView
{
    /**
     * @param  array<string, string>  $names  user id => name
     * @return AccountData
     */
    public static function of(PlanAccount $account, DateTimeImmutable $today, array $names, bool $mayManagePayments): array
    {
        $overdue = 0;

        foreach ($account->overdue($today) as $installment) {
            $overdue += $installment->balance()->cents;
        }

        $cancellation = $account->cancellation();

        return [
            'plan_id' => $account->id()->value,
            'patient_id' => $account->patientId()->value,
            'number' => $account->planNumber(),
            'version' => $account->version(),
            'total_cents' => $account->total()->cents,
            'paid_cents' => $account->paid()->cents,
            'open_cents' => $account->openAmount()->cents,
            'overdue_cents' => $overdue,
            'settled' => $account->isSettled(),
            'cancellation' => $cancellation === null ? null : [
                'cancelled_on' => $cancellation->cancelledOn->format('Y-m-d'),
                'refund_cents' => $cancellation->refund->cents,
                'retained_cents' => $cancellation->retained->cents,
            ],
            'approved_on' => $account->approvedOn()->format('Y-m-d'),
            'may_manage_payments' => $mayManagePayments && $cancellation === null,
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
                'suggested_paid_on' => self::suggestedPaidOn($account, $installment, $today),
                'payments' => array_map(static fn (Payment $payment): array => [
                    'id' => $payment->id->value,
                    'amount_cents' => $payment->amount->cents,
                    'paid_on' => $payment->paidOn->format('Y-m-d'),
                    'payment_method' => $payment->method->value,
                    'recorded_by' => $payment->recordedBy->value,
                    'recorded_by_name' => $names[$payment->recordedBy->value] ?? null,
                    'recorded_at' => $payment->recordedAt->setTimezone($today->getTimezone())->format(DateTimeInterface::ATOM),
                    'reversed' => $payment->isReversed(),
                    'reversal' => $payment->reversal === null ? null : [
                        'by' => $payment->reversal->by->value,
                        'by_name' => $names[$payment->reversal->by->value] ?? null,
                        'at' => $payment->reversal->at->setTimezone($today->getTimezone())->format(DateTimeInterface::ATOM),
                        'reason' => $payment->reversal->reason->value,
                    ],
                ], $installment->payments),
            ], $account->installments()),
        ];
    }

    /**
     * The users an account names: who recorded and who reversed its payments.
     *
     * @return list<string>
     */
    public static function userIdsOf(PlanAccount $account): array
    {
        $ids = [];

        foreach ($account->installments() as $installment) {
            foreach ($installment->payments as $payment) {
                $ids[] = $payment->recordedBy->value;
                $ids[] = $payment->reversal?->by->value;
            }
        }

        return array_values(array_unique(array_filter($ids, is_string(...))));
    }

    /**
     * Today; by credit card, the due date (RN-FIN-011), as long as it is
     * neither in the future nor before the approval (RN-FIN-010).
     */
    private static function suggestedPaidOn(PlanAccount $account, Installment $installment, DateTimeImmutable $today): string
    {
        $todayText = $today->format('Y-m-d');

        if ($installment->line->method !== PaymentMethod::CreditCard) {
            return $todayText;
        }

        return max($account->approvedOn()->format('Y-m-d'), min($installment->line->dueDate->format('Y-m-d'), $todayText));
    }
}
