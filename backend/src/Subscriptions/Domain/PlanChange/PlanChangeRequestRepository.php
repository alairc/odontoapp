<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\PlanChange;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The requests of the current clinic. */
interface PlanChangeRequestRepository
{
    /** The one waiting for a decision, its row locked until the end of the transaction. */
    public function openForUpdate(): ?PlanChangeRequest;

    /**
     * Its row locked until the end of the transaction.
     *
     * @throws DomainException PLAN_CHANGE_NOT_FOUND
     */
    public function getForUpdate(Uuid $id): PlanChangeRequest;

    /** @return list<PlanChangeRequest> the newest first */
    public function all(): array;

    /**
     * @throws DomainException VERSION_CONFLICT, also for a second open request of the account
     */
    public function save(PlanChangeRequest $request): void;
}
