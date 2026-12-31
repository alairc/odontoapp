<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\JoinClause;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Domain\Plan\BillingPeriod;
use OdontoApp\Subscriptions\Domain\Plan\PlanVersion;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlan;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlanRepository;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanDefinition;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanLimits;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanTerms;
use stdClass;

/** subscriptions.plans and plan_versions, on the backoffice role: odonto_app has no grant on them. */
final readonly class PostgresSubscriptionPlanRepository implements SubscriptionPlanRepository
{
    public const string TABLE = 'subscriptions.plans';

    public const string VERSIONS = 'subscriptions.plan_versions';

    public function __construct(private DatabaseManager $db) {}

    public function get(Uuid $id): SubscriptionPlan
    {
        $row = $this->db->connection()->table(self::TABLE.' as p')
            ->join(self::VERSIONS.' as v', static fn (JoinClause $join) => $join->on('v.plan_id', '=', 'p.plan_id')->on('v.number', '=', 'p.current_version'))
            ->where('p.plan_id', $id->value)
            ->select(['p.*', 'v.price_cents', 'v.billing_period', 'v.max_professionals', 'v.max_users', 'v.max_exam_storage_gb', 'v.created_at as version_created_at'])
            ->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('SUBSCRIPTION_PLAN_NOT_FOUND', 'Plano não encontrado.');
        }

        return SubscriptionPlan::restore(
            $id,
            PlanDefinition::fromInput($row->name, $row->description, $row->price_cents, $row->billing_period, $row->max_professionals, $row->max_users, $row->max_exam_storage_gb, $row->visible_on_site),
            $row->active,
            $row->current_version,
            Timestamp::parse($row->version_created_at),
            Timestamp::parse($row->created_at),
            Timestamp::parse($row->updated_at),
            $row->version,
        );
    }

    public function version(Uuid $planId, int $number): PlanVersion
    {
        $row = $this->db->connection()->table(self::VERSIONS)->where('plan_id', $planId->value)->where('number', $number)->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('SUBSCRIPTION_PLAN_NOT_FOUND', 'Plano não encontrado.');
        }

        return new PlanVersion(
            $row->number,
            new PlanTerms(Money::fromCents($row->price_cents), BillingPeriod::from($row->billing_period), new PlanLimits($row->max_professionals, $row->max_users, $row->max_exam_storage_gb)),
            Timestamp::parse($row->created_at),
        );
    }

    public function save(SubscriptionPlan $plan): void
    {
        $table = $this->db->connection()->table(self::TABLE);
        $row = [
            'name' => $plan->name()->value,
            'description' => $plan->description()->value,
            'visible_on_site' => $plan->isVisibleOnSite(),
            'active' => $plan->isActive(),
            'current_version' => $plan->current()->number,
            'version' => $plan->version() + 1,
            'updated_at' => Timestamp::of($plan->updatedAt()),
        ];

        if ($plan->version() === 0) {
            $table->insert([...$row, 'plan_id' => $plan->id()->value, 'created_at' => Timestamp::of($plan->createdAt())]);
        } elseif ($table->where('plan_id', $plan->id()->value)->where('version', $plan->version())->update($row) !== 1) {
            throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
        }

        // A version already stored never changes: the same number is left as it is.
        $terms = $plan->current()->terms;
        $this->db->connection()->table(self::VERSIONS)->insertOrIgnore([
            'plan_id' => $plan->id()->value,
            'number' => $plan->current()->number,
            'price_cents' => $terms->price->cents,
            'billing_period' => $terms->period->value,
            'max_professionals' => $terms->limits->professionals,
            'max_users' => $terms->limits->users,
            'max_exam_storage_gb' => $terms->limits->examStorageGb,
            'created_at' => Timestamp::of($plan->current()->createdAt),
        ]);

        $plan->markPersisted();
    }
}
