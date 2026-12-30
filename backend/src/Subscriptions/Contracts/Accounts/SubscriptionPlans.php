<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The plans as the backoffice manages them (RN-ASS-001, RN-BKO-019). Every write
 * is a use case that asks for the operator and a fresh second factor
 * (RN-BKO-016); the reads need the backoffice role.
 */
interface SubscriptionPlans
{
    /**
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED or VALIDATION_FAILED
     */
    public function create(PlanData $plan): Uuid;

    /**
     * Another price, period or limit makes a new version (RN-ASS-005).
     *
     * @param  int  $expectedVersion  PlanRecord::$version the operator saw
     * @return int the current version of the plan
     *
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED, VALIDATION_FAILED, SUBSCRIPTION_PLAN_NOT_FOUND or VERSION_CONFLICT
     */
    public function update(Uuid $planId, PlanData $plan, int $expectedVersion): int;

    /**
     * RN-ASS-006.
     *
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED, SUBSCRIPTION_PLAN_NOT_FOUND or SUBSCRIPTION_PLAN_UNCHANGED
     */
    public function changeAvailability(Uuid $planId, bool $active): void;

    /** @return list<PlanRecord> the active ones first, then by name */
    public function all(): array;

    public function find(Uuid $planId): ?PlanRecord;

    /** @return list<PlanVersionRecord> the newest first */
    public function versions(Uuid $planId): array;
}
