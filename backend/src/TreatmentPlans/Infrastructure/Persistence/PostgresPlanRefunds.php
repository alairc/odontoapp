<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\PlanRefunds;

/** treatment.plans under RLS (ADR-0004); only a cancelled plan has a refund. */
final readonly class PostgresPlanRefunds implements PlanRefunds
{
    public function __construct(private DatabaseManager $db) {}

    public function refundedCents(string $from, string $to, ?Uuid $responsibleId = null, ?string $method = null): int
    {
        $query = $this->db->connection()->table(PostgresTreatmentPlanRepository::PLANS)->whereBetween('refund_on', [$from, $to]);

        if ($responsibleId !== null) {
            $query->where('responsible_id', $responsibleId->value);
        }

        if ($method !== null) {
            $query->where('refund_method', $method);
        }

        return (int) $query->sum('refund_cents');
    }
}
