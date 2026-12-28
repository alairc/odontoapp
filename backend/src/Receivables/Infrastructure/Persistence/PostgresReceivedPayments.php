<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\Receivables\Contracts\ReceivedPayments;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use stdClass;

/** Payments under RLS (ADR-0004), the same ones PostgresFinancialNumbers sums as received (CA-REL-003). */
final readonly class PostgresReceivedPayments implements ReceivedPayments
{
    public function __construct(private DatabaseManager $db) {}

    public function between(string $from, string $to, ?string $paymentMethod, ?Uuid $responsibleId, int $limit, int $offset): array
    {
        $payments = $this->db->connection()->table('receivables.payments', 'p')
            ->join('receivables.installments as i', 'i.installment_id', '=', 'p.installment_id')
            ->join('receivables.plan_accounts as a', 'a.plan_id', '=', 'i.plan_id')
            ->whereNull('p.reversed_at')
            ->whereBetween('p.paid_on', [$from, $to])
            ->when($paymentMethod !== null, static fn (Builder $query): Builder => $query->where('p.payment_method', $paymentMethod))
            ->when($responsibleId !== null, static fn (Builder $query): Builder => $query->where('a.responsible_id', $responsibleId?->value));

        return [
            'rows' => $this->rows($payments->clone()->limit($limit)->offset($offset)),
            'by_method' => array_map(
                static fn (array $sum): array => ['payment_method' => $sum['key'], 'payments' => $sum['payments'], 'cents' => $sum['cents']],
                $this->sums($payments->clone(), 'p.payment_method'),
            ),
            'by_responsible' => array_map(
                static fn (array $sum): array => ['responsible_id' => $sum['key'], 'payments' => $sum['payments'], 'cents' => $sum['cents']],
                $this->sums($payments->clone(), 'a.responsible_id'),
            ),
        ];
    }

    /**
     * @return list<array{payment_id: string, paid_on: string, amount_cents: int, payment_method: string, patient_id: string, plan_id: string, plan_number: string, installment_number: int, responsible_id: string}>
     */
    private function rows(Builder $payments): array
    {
        $rows = [];

        foreach ($payments
            ->orderBy('p.paid_on')->orderBy('p.recorded_at')->orderBy('p.payment_id')
            ->get(['p.payment_id', 'p.paid_on', 'p.amount_cents', 'p.payment_method', 'a.patient_id', 'a.plan_id', 'a.plan_number', 'i.number', 'a.responsible_id']) as $row) {
            /** @var stdClass $row */
            $rows[] = [
                'payment_id' => (string) $row->payment_id,
                'paid_on' => (string) $row->paid_on,
                'amount_cents' => (int) $row->amount_cents,
                'payment_method' => (string) $row->payment_method,
                'patient_id' => (string) $row->patient_id,
                'plan_id' => (string) $row->plan_id,
                'plan_number' => (string) $row->plan_number,
                'installment_number' => (int) $row->number,
                'responsible_id' => (string) $row->responsible_id,
            ];
        }

        return $rows;
    }

    /**
     * @param  'p.payment_method'|'a.responsible_id'  $column
     * @return list<array{key: string, payments: int, cents: int}>
     */
    private function sums(Builder $payments, string $column): array
    {
        $sums = [];

        foreach ($payments
            ->select("{$column} as key")
            ->selectRaw('COUNT(*) AS payments, SUM(p.amount_cents) AS cents')
            ->groupBy($column)
            ->orderByDesc('cents')->orderBy('key')
            ->get() as $row) {
            /** @var stdClass $row */
            $sums[] = ['key' => (string) $row->key, 'payments' => (int) $row->payments, 'cents' => (int) $row->cents];
        }

        return $sums;
    }
}
