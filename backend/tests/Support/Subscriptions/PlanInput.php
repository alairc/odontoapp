<?php

declare(strict_types=1);

namespace Tests\Support\Subscriptions;

use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanData;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanDefinition;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Backoffice\OnBackofficeRole;

/** Fictitious plans: "Essencial", R$ 199,90 a month, 2 dentists, 5 users, 20 GB. */
final class PlanInput
{
    /**
     * @param  array<string, mixed>  $overrides  named arguments of PlanData
     */
    public static function data(array $overrides = []): PlanData
    {
        return new PlanData(...[
            'name' => 'Essencial',
            'description' => 'Para consultórios com até dois dentistas.',
            'priceCents' => 19990,
            'billingPeriod' => 'monthly',
            'maxProfessionals' => 2,
            'maxUsers' => 5,
            'maxExamStorageGb' => 20,
            'visibleOnSite' => true,
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public static function definition(array $overrides = []): PlanDefinition
    {
        $data = self::data($overrides);

        return PlanDefinition::fromInput($data->name, $data->description, $data->priceCents, $data->billingPeriod, $data->maxProfessionals, $data->maxUsers, $data->maxExamStorageGb, $data->visibleOnSite);
    }

    /**
     * Runs work on the plans as an operator with a recent second factor, on the backoffice role.
     *
     * @template T
     *
     * @param  callable(SubscriptionPlans): T  $work
     * @return T
     */
    public static function manage(callable $work): mixed
    {
        return AsOperator::run(static fn (): mixed => OnBackofficeRole::run(static fn (): mixed => $work(app(SubscriptionPlans::class))));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public static function create(array $overrides = []): Uuid
    {
        return self::manage(static fn (SubscriptionPlans $plans): Uuid => $plans->create(self::data($overrides)));
    }

    public static function find(Uuid $planId): PlanRecord
    {
        return self::manage(static fn (SubscriptionPlans $plans): ?PlanRecord => $plans->find($planId)) ?? throw new \RuntimeException('Plan not found.');
    }

    /**
     * The clinic hires a new plan with these data, outside the backoffice screens.
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function hire(Uuid $clinicId, array $overrides = []): Uuid
    {
        $plan = self::create($overrides);
        AsOperator::run(static fn () => OnBackofficeRole::run(static fn () => app(AccountSubscriptions::class)->start($clinicId, $plan, app(Clock::class)->now())));

        return $plan;
    }

    /** An active plan for a test that only needs an account: the first there is, or a new one. */
    public static function any(): Uuid
    {
        return self::manage(static function (SubscriptionPlans $plans): Uuid {
            $first = $plans->all()[0] ?? null;

            return $first !== null && $first->active ? $first->planId : $plans->create(self::data());
        });
    }
}
