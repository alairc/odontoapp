<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Plan;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

interface SubscriptionPlanRepository
{
    /**
     * @throws DomainException SUBSCRIPTION_PLAN_NOT_FOUND
     */
    public function get(Uuid $id): SubscriptionPlan;

    /**
     * Writes the plan and, when it is new, its current version. Runs inside the
     * transaction of the use case.
     *
     * @throws DomainException VERSION_CONFLICT
     */
    public function save(SubscriptionPlan $plan): void;
}
