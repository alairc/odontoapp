<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\PerformedItems;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanNumber;
use stdClass;

/** treatment.plan_item_executions under RLS (ADR-0004), one row per unit. */
final readonly class PostgresPerformedItems implements PerformedItems
{
    private const string PERFORMED = <<<'SQL'
        SELECT p.patient_id, e.professional_id, p.plan_id, p.number_year, p.number_sequence, i.description, COUNT(*) AS units
        FROM treatment.plan_item_executions e
        JOIN treatment.plan_items i ON i.item_id = e.item_id
        JOIN treatment.plans p ON p.plan_id = e.plan_id
        WHERE e.undone_at IS NULL
            AND e.performed_on BETWEEN CAST(? AS date) AND CAST(? AS date)
            AND p.patient_id = ANY(CAST(? AS uuid[]))
        GROUP BY p.patient_id, e.professional_id, p.plan_id, i.item_id, i.description, i.position
        ORDER BY p.number_year, p.number_sequence, i.position, e.professional_id
        SQL;

    public function __construct(private DatabaseManager $db) {}

    public function between(string $from, string $to, array $patientIds): array
    {
        $ids = '{'.implode(',', array_map(static fn (Uuid $id): string => $id->value, $patientIds)).'}';

        return array_values(array_map(static fn (stdClass $row): array => [
            'patient_id' => (string) $row->patient_id,
            'professional_id' => (string) $row->professional_id,
            'plan_id' => (string) $row->plan_id,
            'plan_number' => (string) new PlanNumber((int) $row->number_year, (int) $row->number_sequence),
            'description' => (string) $row->description,
            'units' => (int) $row->units,
        ], $this->db->connection()->select(self::PERFORMED, [$from, $to, $ids])));
    }
}
