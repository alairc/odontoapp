<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Receivables\Contracts\OverdueAccounts;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use stdClass;

/**
 * Overdue installments under RLS (ADR-0004), with the balance and the
 * exclusions of PostgresFinancialNumbers, so the total is the dashboard's
 * (CA-REL-003). Filters go through bindings only (S-03).
 *
 * @phpstan-import-type OverdueInstallment from OverdueAccounts
 */
final readonly class PostgresOverdueAccounts implements OverdueAccounts
{
    private const string LATE = <<<'SQL'
        WITH late AS (
            SELECT l.*, l.today - l.due_date AS days_overdue
            FROM (
                SELECT a.plan_id, a.plan_number, a.patient_id, a.responsible_id, a.price_table_id,
                    i.number, i.due_date, i.payment_method, CAST(? AS date) AS today,
                    i.amount_cents - COALESCE((SELECT SUM(p.amount_cents) FROM receivables.payments p
                        WHERE p.installment_id = i.installment_id AND p.reversed_at IS NULL), 0) AS balance
                FROM receivables.installments i
                JOIN receivables.plan_accounts a ON a.plan_id = i.plan_id
                WHERE NOT a.patient_removed AND a.cancelled_on IS NULL
                    AND (CAST(? AS date) IS NULL OR i.due_date >= CAST(? AS date))
                    AND (CAST(? AS date) IS NULL OR i.due_date <= CAST(? AS date))
                    AND (CAST(? AS uuid) IS NULL OR a.responsible_id = CAST(? AS uuid))
                    AND (CAST(? AS uuid) IS NULL OR a.price_table_id = CAST(? AS uuid))
            ) l
            WHERE l.balance > 0 AND l.due_date < l.today
        )

        SQL;

    private const string TOTALS = <<<'SQL'
        SELECT COALESCE(SUM(balance), 0) AS cents, COUNT(*) AS installments,
            COUNT(DISTINCT plan_id) AS plans, COUNT(DISTINCT patient_id) AS patients
        FROM late
        SQL;

    private const string ROWS = <<<'SQL'
        SELECT p.*,
            SUM(p.cents) OVER patient AS patient_cents,
            MAX(p.days_overdue) OVER patient AS patient_days_overdue
        FROM (
            SELECT plan_id, plan_number, patient_id, responsible_id, price_table_id,
                SUM(balance) AS cents, MAX(days_overdue) AS days_overdue,
                json_agg(json_build_object(
                    'number', number, 'due_date', due_date, 'days_overdue', days_overdue,
                    'balance_cents', balance, 'payment_method', payment_method
                ) ORDER BY due_date, number) AS installments
            FROM late
            GROUP BY plan_id, plan_number, patient_id, responsible_id, price_table_id
        ) p
        WINDOW patient AS (PARTITION BY p.patient_id)
        ORDER BY patient_days_overdue DESC, patient_cents DESC, p.patient_id, p.days_overdue DESC, p.plan_number
        LIMIT ? OFFSET ?
        SQL;

    public function __construct(private DatabaseManager $db) {}

    public function overdueOn(string $today, ?string $dueFrom, ?string $dueTo, ?Uuid $responsibleId, ?Uuid $priceTableId, int $limit, int $offset): array
    {
        $connection = $this->db->connection();
        $bindings = [
            $today,
            $dueFrom, $dueFrom, $dueTo, $dueTo,
            $responsibleId?->value, $responsibleId?->value,
            $priceTableId?->value, $priceTableId?->value,
        ];
        /** @var stdClass $totals */
        $totals = $connection->selectOne(self::LATE.self::TOTALS, $bindings);
        $rows = [];

        foreach ($connection->select(self::LATE.self::ROWS, [...$bindings, $limit, $offset]) as $row) {
            /** @var stdClass $row */
            /** @var list<OverdueInstallment> $installments */
            $installments = json_decode((string) $row->installments, true, 512, JSON_THROW_ON_ERROR);
            $rows[] = [
                'plan_id' => (string) $row->plan_id,
                'plan_number' => (string) $row->plan_number,
                'patient_id' => (string) $row->patient_id,
                'responsible_id' => (string) $row->responsible_id,
                'price_table_id' => (string) $row->price_table_id,
                'overdue_cents' => (int) $row->cents,
                'days_overdue' => (int) $row->days_overdue,
                'patient_overdue_cents' => (int) $row->patient_cents,
                'installments' => $installments,
            ];
        }

        return [
            'rows' => $rows,
            'totals' => [
                'cents' => (int) $totals->cents,
                'installments' => (int) $totals->installments,
                'plans' => (int) $totals->plans,
                'patients' => (int) $totals->patients,
            ],
        ];
    }
}
