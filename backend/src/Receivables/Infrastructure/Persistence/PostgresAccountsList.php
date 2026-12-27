<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Receivables\Application\Accounts\AccountCriteria;
use OdontoApp\Receivables\Application\Accounts\AccountsList;
use stdClass;

/**
 * The list of accounts in one SQL text with every filter optional, through
 * bindings only (S-03): each account sums its installments and its payments
 * not reversed (RN-FIN-013, RN-FIN-014, RN-FIN-021) under RLS (ADR-0004).
 * The account of a cancelled plan leaves the list, like a removed patient's
 * (RN-PLA-040, T-291).
 */
final readonly class PostgresAccountsList implements AccountsList
{
    private const string ACCOUNTS = <<<'SQL'
        WITH accounts AS (
            SELECT a.plan_id, a.patient_id, a.plan_number, a.responsible_id, a.price_table_id, a.approved_on, a.total_cents,
                SUM(l.amount_cents - l.balance) AS paid_cents,
                a.total_cents - SUM(l.amount_cents - l.balance) AS open_cents,
                COALESCE(SUM(l.balance) FILTER (WHERE l.balance > 0 AND l.due_date < CAST(? AS date)), 0) AS overdue_cents,
                COUNT(*) FILTER (WHERE l.balance > 0 AND l.due_date < CAST(? AS date)) AS overdue_installments,
                COALESCE(SUM(l.balance) FILTER (WHERE l.balance > 0
                    AND (CAST(? AS date) IS NULL OR l.due_date >= CAST(? AS date))
                    AND (CAST(? AS date) IS NULL OR l.due_date <= CAST(? AS date))), 0) AS due_cents,
                MIN(l.due_date) FILTER (WHERE l.balance > 0) AS next_due_date,
                COUNT(*) AS installments_count,
                COUNT(*) FILTER (WHERE l.balance <= 0) AS paid_installments,
                (SELECT MAX(s.paid_on)
                    FROM receivables.payments s
                    JOIN receivables.installments si ON si.installment_id = s.installment_id
                    WHERE si.plan_id = a.plan_id AND s.reversed_at IS NULL) AS last_paid_on,
                (SELECT COALESCE(SUM(r.amount_cents), 0)
                    FROM receivables.payments r
                    JOIN receivables.installments ri ON ri.installment_id = r.installment_id
                    WHERE ri.plan_id = a.plan_id AND r.reversed_at IS NULL
                        AND (CAST(? AS date) IS NULL OR r.paid_on >= CAST(? AS date))
                        AND (CAST(? AS date) IS NULL OR r.paid_on <= CAST(? AS date))) AS received_cents
            FROM receivables.plan_accounts a
            JOIN (
                SELECT i.plan_id, i.amount_cents, i.due_date,
                    i.amount_cents - COALESCE((SELECT SUM(p.amount_cents) FROM receivables.payments p
                        WHERE p.installment_id = i.installment_id AND p.reversed_at IS NULL), 0) AS balance
                FROM receivables.installments i
            ) l ON l.plan_id = a.plan_id
            WHERE NOT a.patient_removed AND a.cancelled_on IS NULL
                AND (CAST(? AS uuid) IS NULL OR a.patient_id = CAST(? AS uuid))
                AND (CAST(? AS text) IS NULL OR position(CAST(? AS text) IN a.plan_number) > 0)
                AND (CAST(? AS uuid) IS NULL OR a.price_table_id = CAST(? AS uuid))
                AND (CAST(? AS uuid) IS NULL OR a.responsible_id = CAST(? AS uuid))
                AND (CAST(? AS boolean) IS NOT TRUE OR a.patient_id = ANY(CAST(? AS uuid[])) OR a.plan_id = ANY(CAST(? AS uuid[])))
                AND (CAST(? AS text) IS DISTINCT FROM 'due' OR EXISTS (
                    SELECT 1 FROM receivables.installments d
                    WHERE d.plan_id = a.plan_id
                        AND (CAST(? AS date) IS NULL OR d.due_date >= CAST(? AS date))
                        AND (CAST(? AS date) IS NULL OR d.due_date <= CAST(? AS date))))
                AND (CAST(? AS text) IS DISTINCT FROM 'paid' OR EXISTS (
                    SELECT 1 FROM receivables.payments q
                    JOIN receivables.installments qi ON qi.installment_id = q.installment_id
                    WHERE qi.plan_id = a.plan_id AND q.reversed_at IS NULL
                        AND (CAST(? AS date) IS NULL OR q.paid_on >= CAST(? AS date))
                        AND (CAST(? AS date) IS NULL OR q.paid_on <= CAST(? AS date))))
            GROUP BY a.plan_id
        ), filtered AS (
            SELECT * FROM accounts
            WHERE CAST(? AS text) IS NULL
                OR (CAST(? AS text) = 'open' AND open_cents > 0)
                OR (CAST(? AS text) = 'settled' AND open_cents <= 0)
                OR (CAST(? AS text) = 'overdue' AND overdue_cents > 0)
        )

        SQL;

    private const string SUMMARY = <<<'SQL'
        SELECT
            (SELECT COUNT(*) FROM accounts) AS all_count,
            (SELECT COUNT(*) FROM accounts WHERE open_cents > 0) AS open_count,
            (SELECT COUNT(*) FROM accounts WHERE open_cents <= 0) AS settled_count,
            (SELECT COUNT(*) FROM accounts WHERE overdue_cents > 0) AS overdue_count,
            COUNT(*) AS count,
            COALESCE(SUM(total_cents), 0) AS total_cents,
            COALESCE(SUM(paid_cents), 0) AS paid_cents,
            COALESCE(SUM(open_cents), 0) AS open_cents,
            COALESCE(SUM(overdue_cents), 0) AS overdue_cents,
            COALESCE(SUM(due_cents), 0) AS due_cents,
            COALESCE(SUM(received_cents), 0) AS received_cents
        FROM filtered
        SQL;

    private const string ROWS = <<<'SQL'
        SELECT * FROM filtered
        ORDER BY approved_on DESC, plan_number DESC
        LIMIT ? OFFSET ?
        SQL;

    public function __construct(private DatabaseManager $db) {}

    public function find(AccountCriteria $criteria): array
    {
        $connection = $this->db->connection();
        $bindings = $this->bindings($criteria);
        /** @var stdClass $summary */
        $summary = $connection->selectOne(self::ACCOUNTS.self::SUMMARY, $bindings);
        $rows = [];

        foreach ($connection->select(self::ACCOUNTS.self::ROWS, [...$bindings, $criteria->limit, $criteria->offset]) as $row) {
            /** @var stdClass $row */
            $rows[] = [
                'plan_id' => (string) $row->plan_id,
                'patient_id' => (string) $row->patient_id,
                'number' => (string) $row->plan_number,
                'responsible_id' => (string) $row->responsible_id,
                'price_table_id' => (string) $row->price_table_id,
                'approved_on' => (string) $row->approved_on,
                'total_cents' => (int) $row->total_cents,
                'paid_cents' => (int) $row->paid_cents,
                'open_cents' => (int) $row->open_cents,
                'overdue_cents' => (int) $row->overdue_cents,
                'overdue_installments' => (int) $row->overdue_installments,
                'due_cents' => (int) $row->due_cents,
                'received_cents' => (int) $row->received_cents,
                'next_due_date' => $row->next_due_date === null ? null : (string) $row->next_due_date,
                'last_paid_on' => $row->last_paid_on === null ? null : (string) $row->last_paid_on,
                'installments_count' => (int) $row->installments_count,
                'paid_installments' => (int) $row->paid_installments,
            ];
        }

        return [
            'rows' => $rows,
            'counts' => [
                'all' => (int) $summary->all_count,
                'open' => (int) $summary->open_count,
                'settled' => (int) $summary->settled_count,
                'overdue' => (int) $summary->overdue_count,
            ],
            'totals' => [
                'count' => (int) $summary->count,
                'total_cents' => (int) $summary->total_cents,
                'paid_cents' => (int) $summary->paid_cents,
                'open_cents' => (int) $summary->open_cents,
                'overdue_cents' => (int) $summary->overdue_cents,
                'due_cents' => (int) $summary->due_cents,
                'received_cents' => (int) $summary->received_cents,
            ],
        ];
    }

    /**
     * The values of the "?" of ACCOUNTS, in their order.
     *
     * @return list<string|bool|null>
     */
    private function bindings(AccountCriteria $c): array
    {
        $searching = $c->searchPatientIds !== null || $c->searchPlanIds !== null;

        return [
            $c->today, $c->today,
            $c->from, $c->from, $c->to, $c->to,
            $c->from, $c->from, $c->to, $c->to,
            $c->patientId, $c->patientId,
            $c->number, $c->number,
            $c->priceTableId, $c->priceTableId,
            $c->responsibleId, $c->responsibleId,
            $searching, self::array($c->searchPatientIds ?? []), self::array($c->searchPlanIds ?? []),
            $c->period, $c->from, $c->from, $c->to, $c->to,
            $c->period, $c->from, $c->from, $c->to, $c->to,
            $c->status, $c->status, $c->status, $c->status,
        ];
    }

    /**
     * A PostgreSQL array literal of ids already checked as UUIDs.
     *
     * @param  list<string>  $ids
     */
    private static function array(array $ids): string
    {
        return '{'.implode(',', $ids).'}';
    }
}
