<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The requests of the clinics to change plans, as the backoffice decides them
 * (RN-ASS-070, RN-BKO-019). Reads cross accounts through a view that only the
 * backoffice role may read (T-100).
 */
interface PlanChanges
{
    /**
     * The open ones come from the oldest to the newest; the others, the newest first.
     *
     * @param  string|null  $status  open, confirmed, rejected or replaced; null for every one
     */
    public function search(?string $status, int $page, int $perPage): PlanChangePage;

    public function find(Uuid $requestId): ?PlanChangeRecord;

    /** @return list<ExceededLimit> what the clinic uses above the limits of the plan asked for (RN-ASS-011) */
    public function exceededLimits(PlanChangeRecord $request): array;

    /**
     * @throws DomainException OPERATOR_REQUIRED, CLINIC_NOT_FOUND, PLAN_CHANGE_NOT_FOUND, PLAN_CHANGE_NOT_OPEN or SUBSCRIPTION_PLAN_UNAVAILABLE
     */
    public function confirm(Uuid $clinicId, Uuid $requestId): void;

    /**
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, CLINIC_NOT_FOUND, PLAN_CHANGE_NOT_FOUND or PLAN_CHANGE_NOT_OPEN
     */
    public function reject(Uuid $clinicId, Uuid $requestId, string $reason): void;
}
