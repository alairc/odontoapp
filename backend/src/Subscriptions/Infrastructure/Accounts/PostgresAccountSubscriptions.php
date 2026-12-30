<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Accounts;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Application\ExtendTrial\ExtendTrial;
use OdontoApp\Subscriptions\Application\MoveToCurrentVersion\MoveToCurrentVersion;
use OdontoApp\Subscriptions\Application\StartSubscription\StartSubscription;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscription;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSubscriptionPlanRepository;
use stdClass;

/** AccountSubscriptions for the backoffice: writes through the use cases, reads through the view across accounts (T-100). */
final readonly class PostgresAccountSubscriptions implements AccountSubscriptions
{
    public const string VIEW = 'subscriptions.backoffice_subscriptions';

    public function __construct(
        private DatabaseManager $db,
        private StartSubscription $startSubscription,
        private ExtendTrial $extendTrial,
        private MoveToCurrentVersion $moveToCurrentVersion,
    ) {}

    public function checkPlan(string $planId): Uuid
    {
        if (trim($planId) === '') {
            throw self::onPlan('SUBSCRIPTION_PLAN_REQUIRED', 'Escolha o plano.');
        }

        try {
            $id = new Uuid($planId);
        } catch (DomainException) {
            throw self::unavailable();
        }

        return $this->db->connection()->table(PostgresSubscriptionPlanRepository::TABLE)->where('plan_id', $id->value)->where('active', true)->exists()
            ? $id
            : throw self::unavailable();
    }

    public function start(Uuid $clinicId, Uuid $planId, DateTimeImmutable $approvedAt): void
    {
        $this->startSubscription->handle($clinicId, $planId, $approvedAt);
    }

    public function extendTrial(Uuid $clinicId, string $endsOn, string $reason): void
    {
        $this->extendTrial->handle($clinicId, $endsOn, $reason);
    }

    public function moveToCurrentVersion(Uuid $clinicId): void
    {
        $this->moveToCurrentVersion->handle($clinicId);
    }

    public function outdated(Uuid $planId): array
    {
        /** @var list<string> $ids */
        $ids = $this->db->connection()->table(self::VIEW)
            ->where('plan_id', $planId->value)
            ->whereColumn('plan_version', '<', 'current_version')
            ->orderBy('clinic_id')
            ->pluck('clinic_id')
            ->all();

        return array_map(static fn (string $id): Uuid => new Uuid($id), $ids);
    }

    public function of(array $clinicIds): array
    {
        $rows = $this->db->connection()->table(self::VIEW)
            ->whereIn('clinic_id', array_map(static fn (Uuid $id): string => $id->value, $clinicIds))
            ->get();
        $subscriptions = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $subscriptions[$row->clinic_id] = new AccountSubscription(
                new Uuid($row->clinic_id),
                new Uuid($row->plan_id),
                $row->plan_name,
                $row->plan_version,
                $row->current_version,
                $row->price_cents,
                $row->billing_period,
                $row->max_professionals,
                $row->max_users,
                $row->max_exam_storage_gb,
                Timestamp::parse($row->trial_ends_on),
                Timestamp::parse($row->first_cycle_on),
                Timestamp::parse($row->next_cycle_on),
                Timestamp::parseNullable($row->new_price_from),
                $row->billed_price_cents,
                $row->billed_period,
            );
        }

        return $subscriptions;
    }

    private static function unavailable(): DomainException
    {
        return self::onPlan('SUBSCRIPTION_PLAN_UNAVAILABLE', 'Este plano está desativado. Escolha outro.');
    }

    private static function onPlan(string $code, string $message): DomainException
    {
        return DomainException::businessRule(Violations::DEFAULT_CODE, Violations::DEFAULT_MESSAGE, new Violation($code, $message, 'plan_id'));
    }
}
