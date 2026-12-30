<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Domain\Subscription\Subscription;
use OdontoApp\Subscriptions\Domain\Subscription\SubscriptionRepository;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;
use stdClass;

/** subscriptions.subscriptions under RLS: one row for the clinic of the tenant. */
final readonly class PostgresSubscriptionRepository implements SubscriptionRepository
{
    public const string TABLE = 'subscriptions.subscriptions';

    public function __construct(private DatabaseManager $db) {}

    public function get(): Subscription
    {
        return self::restore($this->db->connection()->table(self::TABLE)->first());
    }

    public function getForUpdate(): Subscription
    {
        return self::restore($this->db->connection()->table(self::TABLE)->lockForUpdate()->first());
    }

    private static function restore(?object $row): Subscription
    {
        if (! $row instanceof stdClass) {
            throw DomainException::notFound('SUBSCRIPTION_NOT_FOUND', 'Esta conta ainda não tem plano.');
        }

        return Subscription::restore(
            new Uuid($row->subscription_id),
            new Uuid($row->clinic_id),
            new Uuid($row->plan_id),
            $row->plan_version,
            TrialPeriod::endingOn(Timestamp::parse($row->trial_ends_on)),
            Timestamp::parse($row->first_cycle_on),
            Timestamp::parse($row->next_cycle_on),
            $row->billed_plan_version,
            Timestamp::parseNullable($row->new_price_from),
            $row->trial_document,
            Timestamp::parse($row->created_at),
            Timestamp::parse($row->updated_at),
            $row->version,
            Timestamp::parseNullable($row->delinquency_announced_on),
        );
    }

    public function save(Subscription $subscription): void
    {
        $table = $this->db->connection()->table(self::TABLE);
        $row = [
            'trial_ends_on' => $subscription->trial()->endsOn->format('Y-m-d'),
            'first_cycle_on' => $subscription->firstCycleOn()->format('Y-m-d'),
            'plan_id' => $subscription->planId()->value,
            'plan_version' => $subscription->planVersion(),
            'next_cycle_on' => $subscription->nextCycleOn()->format('Y-m-d'),
            'billed_plan_version' => $subscription->billedVersion(),
            'new_price_from' => $subscription->newPriceFrom()?->format('Y-m-d'),
            'delinquency_announced_on' => $subscription->delinquencyAnnouncedOn()?->format('Y-m-d'),
            'version' => $subscription->version() + 1,
            'updated_at' => Timestamp::of($subscription->updatedAt()),
        ];

        if ($subscription->version() === 0) {
            try {
                $table->insert([
                    ...$row,
                    'subscription_id' => $subscription->id()->value,
                    'clinic_id' => $subscription->clinicId()->value,
                    'trial_document' => $subscription->trialDocument(),
                    'created_at' => Timestamp::of($subscription->createdAt()),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw DomainException::conflict('SUBSCRIPTION_ALREADY_EXISTS', 'Esta conta já tem um plano.');
            }
        } elseif ($table->where('subscription_id', $subscription->id()->value)->where('version', $subscription->version())->update($row) !== 1) {
            throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
        }

        $subscription->markPersisted();
    }
}
