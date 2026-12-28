<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\TreatmentPlans\Contracts\PlanItemSearch;

/**
 * treatment.plan_items under RLS, compared through unaccent like the search of
 * patients (RN-PAC-020). A plan approved once keeps approved_at, whatever
 * happens to it after.
 */
final readonly class PostgresPlanItemSearch implements PlanItemSearch
{
    public function __construct(private DatabaseManager $db) {}

    public function approvedWithItemContaining(string $text, int $limit): array
    {
        $contains = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text).'%';

        $ids = $this->db->connection()->table(PostgresTreatmentPlanRepository::ITEMS.' as i')
            ->join(PostgresTreatmentPlanRepository::PLANS.' as p', 'p.plan_id', '=', 'i.plan_id')
            ->whereNotNull('p.approved_at')
            ->whereRaw('unaccent(lower(i.description)) LIKE unaccent(lower(?))', [$contains])
            ->orderBy('i.plan_id')
            ->limit($limit)
            ->distinct()
            ->pluck('i.plan_id')
            ->all();

        return array_values(array_map(static fn (mixed $id): string => is_string($id) ? $id : '', $ids));
    }
}
