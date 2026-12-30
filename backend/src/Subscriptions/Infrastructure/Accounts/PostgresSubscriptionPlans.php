<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Accounts;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Application\ChangePlanAvailability\ChangePlanAvailability;
use OdontoApp\Subscriptions\Application\CreatePlan\CreatePlan;
use OdontoApp\Subscriptions\Application\EditPlan\EditPlan;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanData;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanVersionRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSubscriptionPlanRepository;
use stdClass;

/** SubscriptionPlans for the backoffice: writes through the use cases, reads on the connection of the request. */
final readonly class PostgresSubscriptionPlans implements SubscriptionPlans
{
    public function __construct(
        private DatabaseManager $db,
        private CreatePlan $createPlan,
        private EditPlan $editPlan,
        private ChangePlanAvailability $changePlanAvailability,
    ) {}

    public function create(PlanData $plan): Uuid
    {
        return $this->createPlan->handle($plan);
    }

    public function update(Uuid $planId, PlanData $plan, int $expectedVersion): int
    {
        return $this->editPlan->handle($planId, $plan, $expectedVersion);
    }

    public function changeAvailability(Uuid $planId, bool $active): void
    {
        $this->changePlanAvailability->handle($planId, $active);
    }

    public function all(): array
    {
        return array_values(array_map(self::record(...), $this->plans()->orderByDesc('p.active')->orderBy('p.name')->orderBy('p.plan_id')->get()->all()));
    }

    public function find(Uuid $planId): ?PlanRecord
    {
        $row = $this->plans()->where('p.plan_id', $planId->value)->first();

        return $row instanceof stdClass ? self::record($row) : null;
    }

    public function versions(Uuid $planId): array
    {
        $rows = $this->db->connection()->table(PostgresSubscriptionPlanRepository::VERSIONS.' as v')
            ->where('v.plan_id', $planId->value)
            ->select('v.*')
            ->selectSub($this->accounts()->whereColumn('s.plan_id', 'v.plan_id')->whereColumn('s.plan_version', 'v.number'), 'accounts')
            ->orderByDesc('v.number')
            ->get()->all();

        return array_values(array_map(static fn (stdClass $row): PlanVersionRecord => new PlanVersionRecord(
            $row->number,
            $row->price_cents,
            $row->billing_period,
            $row->max_professionals,
            $row->max_users,
            $row->max_exam_storage_gb,
            Timestamp::parse($row->created_at),
            $row->accounts,
        ), $rows));
    }

    private function plans(): Builder
    {
        return $this->db->connection()->table(PostgresSubscriptionPlanRepository::TABLE.' as p')
            ->join(PostgresSubscriptionPlanRepository::VERSIONS.' as v', static fn (JoinClause $join) => $join->on('v.plan_id', '=', 'p.plan_id')->on('v.number', '=', 'p.current_version'))
            ->select(['p.plan_id', 'p.name', 'p.description', 'p.visible_on_site', 'p.active', 'p.current_version', 'p.version', 'v.price_cents', 'v.billing_period', 'v.max_professionals', 'v.max_users', 'v.max_exam_storage_gb'])
            ->selectSub($this->accounts()->whereColumn('s.plan_id', 'p.plan_id'), 'accounts');
    }

    private function accounts(): Builder
    {
        return $this->db->connection()->table(PostgresAccountSubscriptions::VIEW.' as s')->selectRaw('count(*)');
    }

    private static function record(stdClass $row): PlanRecord
    {
        return new PlanRecord(
            new Uuid($row->plan_id),
            new PlanData($row->name, $row->description, $row->price_cents, $row->billing_period, $row->max_professionals, $row->max_users, $row->max_exam_storage_gb, $row->visible_on_site),
            $row->active,
            $row->current_version,
            $row->accounts,
            $row->version,
        );
    }
}
