<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Receivables\Contracts\FinancialNumbers;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use stdClass;

/**
 * Sums over the accounts under RLS (ADR-0004), with the balance of
 * PostgresAccountsList: the installment less its payments not reversed. What
 * is still to pay leaves out cancelled plans and removed patients, as the list
 * does; what was received does not (RN-REL-004).
 */
final readonly class PostgresFinancialNumbers implements FinancialNumbers
{
    private const string RECEIVED = <<<'SQL'
        SELECT COALESCE(SUM(p.amount_cents), 0) AS cents
        FROM receivables.payments p
        JOIN receivables.installments i ON i.installment_id = p.installment_id
        JOIN receivables.plan_accounts a ON a.plan_id = i.plan_id
        WHERE p.reversed_at IS NULL
            AND p.paid_on BETWEEN CAST(? AS date) AND CAST(? AS date)
            AND (CAST(? AS uuid) IS NULL OR a.responsible_id = CAST(? AS uuid))
        SQL;

    private const string TO_PAY = <<<'SQL'
        SELECT COALESCE(SUM(l.balance), 0) AS cents, COUNT(*) AS installments, COUNT(DISTINCT l.patient_id) AS patients
        FROM (
            SELECT a.patient_id, i.amount_cents - COALESCE((SELECT SUM(p.amount_cents) FROM receivables.payments p
                WHERE p.installment_id = i.installment_id AND p.reversed_at IS NULL), 0) AS balance
            FROM receivables.installments i
            JOIN receivables.plan_accounts a ON a.plan_id = i.plan_id
            WHERE NOT a.patient_removed AND a.cancelled_on IS NULL
                AND (CAST(? AS date) IS NULL OR i.due_date >= CAST(? AS date))
                AND i.due_date < CAST(? AS date) + CAST(? AS integer)
                AND (CAST(? AS uuid) IS NULL OR a.responsible_id = CAST(? AS uuid))
        ) l
        WHERE l.balance > 0
        SQL;

    public function __construct(private DatabaseManager $db) {}

    public function receivedCents(string $from, string $to, ?Uuid $responsibleId = null): int
    {
        /** @var stdClass $row */
        $row = $this->db->connection()->selectOne(self::RECEIVED, [$from, $to, $responsibleId?->value, $responsibleId?->value]);

        return (int) $row->cents;
    }

    public function dueCents(string $from, string $to, ?Uuid $responsibleId = null): int
    {
        return $this->toPay($from, $to, true, $responsibleId)['cents'];
    }

    public function overdue(string $today, ?Uuid $responsibleId = null): array
    {
        return $this->toPay(null, $today, false, $responsibleId);
    }

    /**
     * @return array{cents: int, installments: int, patients: int}
     */
    private function toPay(?string $from, string $to, bool $lastDayIncluded, ?Uuid $responsibleId): array
    {
        /** @var stdClass $row */
        $row = $this->db->connection()->selectOne(self::TO_PAY, [$from, $from, $to, $lastDayIncluded ? 1 : 0, $responsibleId?->value, $responsibleId?->value]);

        return ['cents' => (int) $row->cents, 'installments' => (int) $row->installments, 'patients' => (int) $row->patients];
    }
}
