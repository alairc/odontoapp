<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\PlanChange;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Subscription\Subscription;

/**
 * The titular asks for another plan and the backoffice decides (RN-ASS-070). It
 * keeps the plan the account had and the exam storage in use on that day: the
 * backoffice role has no access to the clinical data (ADR-0004) and needs the
 * number to be warned about a smaller limit (RN-ASS-011).
 */
final class PlanChangeRequest extends AggregateRoot
{
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $fromPlanId,
        private readonly int $fromVersion,
        private readonly RequestedPlan $plan,
        private readonly int $examStorageBytes,
        private readonly Uuid $requestedBy,
        private readonly DateTimeImmutable $requestedAt,
        private PlanChangeStatus $status,
        private ?DateTimeImmutable $decidedAt,
        private ?string $rejectionReason = null,
    ) {}

    /**
     * @throws DomainException VALIDATION_FAILED with PLAN_CHANGE_SAME_PLAN on plan_id
     */
    public static function ask(Uuid $id, Subscription $subscription, RequestedPlan $plan, int $examStorageBytes, Uuid $requestedBy, DateTimeImmutable $now): self
    {
        if ($plan->planId->equals($subscription->planId())) {
            throw DomainException::businessRule(Violations::DEFAULT_CODE, Violations::DEFAULT_MESSAGE, new Violation('PLAN_CHANGE_SAME_PLAN', 'Este já é o plano da conta. Escolha outro.', 'plan_id'));
        }

        return new self($id, $subscription->clinicId(), $subscription->planId(), $subscription->planVersion(), $plan, $examStorageBytes, $requestedBy, $now, PlanChangeStatus::Open, null);
    }

    /** Rebuilds a stored request (repository only). The reason of a rejection is internal and is not read back. */
    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $fromPlanId,
        int $fromVersion,
        RequestedPlan $plan,
        int $examStorageBytes,
        Uuid $requestedBy,
        DateTimeImmutable $requestedAt,
        PlanChangeStatus $status,
        ?DateTimeImmutable $decidedAt,
        int $version,
    ): self {
        $request = new self($id, $clinicId, $fromPlanId, $fromVersion, $plan, $examStorageBytes, $requestedBy, $requestedAt, $status, $decidedAt);
        $request->restoreVersion($version);

        return $request;
    }

    /**
     * @throws DomainException PLAN_CHANGE_NOT_OPEN
     */
    public function confirm(DateTimeImmutable $now): void
    {
        $this->decide(PlanChangeStatus::Confirmed, $now);
    }

    /**
     * @throws DomainException PLAN_CHANGE_NOT_OPEN
     */
    public function reject(string $reason, DateTimeImmutable $now): void
    {
        $this->decide(PlanChangeStatus::Rejected, $now);
        $this->rejectionReason = $reason;
    }

    /**
     * Another request of the same account takes its place.
     *
     * @throws DomainException PLAN_CHANGE_NOT_OPEN
     */
    public function replace(DateTimeImmutable $now): void
    {
        $this->decide(PlanChangeStatus::Replaced, $now);
    }

    private function decide(PlanChangeStatus $status, DateTimeImmutable $now): void
    {
        if ($this->status !== PlanChangeStatus::Open) {
            throw DomainException::conflict('PLAN_CHANGE_NOT_OPEN', 'Este pedido já foi decidido ou trocado por outro. Recarregue a página.');
        }

        $this->status = $status;
        $this->decidedAt = $now;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function fromPlanId(): Uuid
    {
        return $this->fromPlanId;
    }

    public function fromVersion(): int
    {
        return $this->fromVersion;
    }

    public function plan(): RequestedPlan
    {
        return $this->plan;
    }

    public function examStorageBytes(): int
    {
        return $this->examStorageBytes;
    }

    public function requestedBy(): Uuid
    {
        return $this->requestedBy;
    }

    public function requestedAt(): DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function status(): PlanChangeStatus
    {
        return $this->status;
    }

    public function decidedAt(): ?DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function rejectionReason(): ?string
    {
        return $this->rejectionReason;
    }
}
