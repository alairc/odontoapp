<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Subscription;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlan;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;

/**
 * The subscription of an account (RN-ASS-025): the version of the plan it
 * hired, the trial and the day the first cycle starts. Whether it is in trial
 * comes from the dates, never from a stored status (ADR-0013 §3).
 */
final class Subscription extends AggregateRoot
{
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $planId,
        private readonly int $planVersion,
        private TrialPeriod $trial,
        private DateTimeImmutable $firstCycleOn,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {}

    /**
     * The trial counts from the approval (RN-ASS-040). An account older than the
     * trial that only now gets a plan starts its first cycle today, never in the past.
     *
     * @param  DateTimeImmutable  $approvedAt  in the time zone of the clinic, like $now
     *
     * @throws DomainException SUBSCRIPTION_PLAN_UNAVAILABLE
     */
    public static function start(Uuid $id, Uuid $clinicId, SubscriptionPlan $plan, DateTimeImmutable $approvedAt, DateTimeImmutable $now): self
    {
        if (! $plan->isActive()) {
            throw DomainException::businessRule('SUBSCRIPTION_PLAN_UNAVAILABLE', 'Este plano está desativado. Escolha outro.');
        }

        $trial = TrialPeriod::of($approvedAt);

        return new self($id, $clinicId, $plan->id(), $plan->current()->number, $trial, max($trial->dayAfter(), TrialPeriod::day($now)), $now, $now);
    }

    /** Rebuilds a stored subscription (repository only). */
    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $planId,
        int $planVersion,
        TrialPeriod $trial,
        DateTimeImmutable $firstCycleOn,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
        int $version,
    ): self {
        $subscription = new self($id, $clinicId, $planId, $planVersion, $trial, $firstCycleOn, $createdAt, $updatedAt);
        $subscription->restoreVersion($version);

        return $subscription;
    }

    /**
     * RN-ASS-043. After the trial the invoices have begun, so there is nothing left to extend.
     *
     * @param  DateTimeImmutable  $now  in the time zone of the clinic
     *
     * @throws DomainException TRIAL_ENDED or TRIAL_END_NOT_LATER
     */
    public function extendTrial(DateTimeImmutable $endsOn, DateTimeImmutable $now): void
    {
        if (! $this->trial->includes($now)) {
            throw DomainException::conflict('TRIAL_ENDED', 'O período de teste desta conta já terminou.');
        }

        $this->trial = $this->trial->extendedTo($endsOn);
        $this->firstCycleOn = $this->trial->dayAfter();
        $this->updatedAt = $now;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function planId(): Uuid
    {
        return $this->planId;
    }

    public function planVersion(): int
    {
        return $this->planVersion;
    }

    public function trial(): TrialPeriod
    {
        return $this->trial;
    }

    public function firstCycleOn(): DateTimeImmutable
    {
        return $this->firstCycleOn;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
