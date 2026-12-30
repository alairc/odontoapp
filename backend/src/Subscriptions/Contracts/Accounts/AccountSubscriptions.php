<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The subscriptions as the backoffice manages them (RN-ASS-025, RN-ASS-043).
 * Writes are use cases that ask for the operator; reads cross accounts through
 * a view that only the backoffice role may read (T-100).
 */
interface AccountSubscriptions
{
    /**
     * Checks the plan chosen for an account before the account exists.
     *
     * @throws DomainException VALIDATION_FAILED on plan_id
     */
    public function checkPlan(string $planId): Uuid;

    /**
     * The account hires the current version of the plan, with 60 days of trial from the approval.
     *
     * @throws DomainException OPERATOR_REQUIRED, CLINIC_NOT_FOUND, SUBSCRIPTION_PLAN_NOT_FOUND,
     *                         SUBSCRIPTION_PLAN_UNAVAILABLE or SUBSCRIPTION_ALREADY_EXISTS
     */
    public function start(Uuid $clinicId, Uuid $planId, DateTimeImmutable $approvedAt): void;

    /**
     * @param  string  $endsOn  the new last day, Y-m-d
     *
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, CLINIC_NOT_FOUND, SUBSCRIPTION_NOT_FOUND,
     *                         TRIAL_END_INVALID, TRIAL_END_NOT_LATER, TRIAL_ENDED or VERSION_CONFLICT
     */
    public function extendTrial(Uuid $clinicId, string $endsOn, string $reason): void;

    /**
     * The account takes the current version of its plan, with the new price 30 days later (RN-ASS-005).
     *
     * @throws DomainException OPERATOR_REQUIRED, CLINIC_NOT_FOUND, SUBSCRIPTION_NOT_FOUND or SUBSCRIPTION_ALREADY_CURRENT
     */
    public function moveToCurrentVersion(Uuid $clinicId): void;

    /** @return list<Uuid> the accounts still in an older version of the plan */
    public function outdated(Uuid $planId): array;

    /**
     * @param  list<Uuid>  $clinicIds
     * @return array<string, AccountSubscription> by clinic_id; an account without plan is absent
     */
    public function of(array $clinicIds): array;
}
