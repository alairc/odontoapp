<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Subscription;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Plan\BillingPeriod;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlan;
use OdontoApp\Subscriptions\Domain\ValueObject\BillingCycle;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;

/**
 * The subscription of an account (RN-ASS-025): the version of the plan it
 * hired, the trial and the day the first cycle starts. Whether it is in trial
 * comes from the dates, never from a stored status (ADR-0013 §3).
 */
final class Subscription extends AggregateRoot
{
    /** RN-ASS-005: days between the notice of a new price and the first invoice with it. */
    public const int DAYS_OF_NOTICE = 30;

    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private Uuid $planId,
        private int $planVersion,
        private TrialPeriod $trial,
        private DateTimeImmutable $firstCycleOn,
        private DateTimeImmutable $nextCycleOn,
        private int $billedVersion,
        private ?DateTimeImmutable $newPriceFrom,
        private readonly ?string $trialDocument,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
        private ?DateTimeImmutable $delinquencyAnnouncedOn = null,
    ) {}

    /**
     * The trial counts from the approval (RN-ASS-040). An account older than the
     * trial that only now gets a plan starts its first cycle today, never in the past.
     *
     * A document has one trial (RN-ASS-041): with it already used, there is none, and
     * the first cycle starts today.
     *
     * @param  DateTimeImmutable  $approvedAt  in the time zone of the clinic, like $now
     * @param  string  $document  the CPF or CNPJ of the account
     * @param  bool  $hadTrial  in this account or another
     *
     * @throws DomainException SUBSCRIPTION_PLAN_UNAVAILABLE
     */
    public static function start(Uuid $id, Uuid $clinicId, SubscriptionPlan $plan, DateTimeImmutable $approvedAt, DateTimeImmutable $now, string $document, bool $hadTrial): self
    {
        self::assertAvailable($plan);
        $trial = $hadTrial ? TrialPeriod::endingOn(TrialPeriod::day($now)->modify('-1 day')) : TrialPeriod::of($approvedAt);

        $firstCycleOn = max($trial->dayAfter(), TrialPeriod::day($now));
        $version = $plan->current()->number;

        return new self($id, $clinicId, $plan->id(), $version, $trial, $firstCycleOn, $firstCycleOn, $version, null, $hadTrial ? null : $document, $now, $now);
    }

    /** Rebuilds a stored subscription (repository only). */
    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $planId,
        int $planVersion,
        TrialPeriod $trial,
        DateTimeImmutable $firstCycleOn,
        DateTimeImmutable $nextCycleOn,
        int $billedVersion,
        ?DateTimeImmutable $newPriceFrom,
        ?string $trialDocument,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
        int $version,
        ?DateTimeImmutable $delinquencyAnnouncedOn = null,
    ): self {
        $subscription = new self($id, $clinicId, $planId, $planVersion, $trial, $firstCycleOn, $nextCycleOn, $billedVersion, $newPriceFrom, $trialDocument, $createdAt, $updatedAt, $delinquencyAnnouncedOn);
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
        $this->nextCycleOn = $this->firstCycleOn;
        $this->updatedAt = $now;
    }

    /**
     * RN-ASS-005: the account goes to the current version of its plan. The limits
     * change now; the price, only in invoices issued 30 days after the notice.
     *
     * @param  DateTimeImmutable  $now  in the time zone of the clinic, the day of the notice
     * @return DateTimeImmutable the first day with the new price
     *
     * @throws DomainException SUBSCRIPTION_ALREADY_CURRENT
     */
    public function moveToCurrentVersion(SubscriptionPlan $plan, DateTimeImmutable $now): DateTimeImmutable
    {
        if ($plan->current()->number === $this->planVersion) {
            throw DomainException::conflict('SUBSCRIPTION_ALREADY_CURRENT', 'Esta conta já está na versão atual do plano.');
        }

        $today = TrialPeriod::day($now);
        $this->billedVersion = $this->versionBilledOn($today);
        $this->planVersion = $plan->current()->number;
        $this->newPriceFrom = $newPriceFrom = $today->modify('+'.self::DAYS_OF_NOTICE.' days');
        $this->updatedAt = $now;

        return $newPriceFrom;
    }

    /**
     * The account goes to another plan, asked for by its titular (RN-ASS-070,
     * RN-ASS-071): the limits change now and the price in the next invoice, on
     * the day it already had. That is why the 30 days of RN-ASS-005 do not apply.
     *
     * @param  int  $version  the one the titular saw, which may not be the current one any more
     *
     * @throws DomainException SUBSCRIPTION_PLAN_UNAVAILABLE
     */
    public function changePlan(SubscriptionPlan $plan, int $version, DateTimeImmutable $now): void
    {
        self::assertAvailable($plan);
        $this->planId = $plan->id();
        $this->planVersion = $version;
        $this->billedVersion = $version;
        $this->newPriceFrom = null;
        $this->updatedAt = $now;
    }

    private static function assertAvailable(SubscriptionPlan $plan): void
    {
        if (! $plan->isActive()) {
            throw DomainException::businessRule('SUBSCRIPTION_PLAN_UNAVAILABLE', 'Este plano está desativado. Escolha outro.');
        }
    }

    /** The version whose price an invoice issued on this day takes (RN-ASS-005). */
    public function versionBilledOn(DateTimeImmutable $day): int
    {
        return $this->newPriceFrom === null || $day >= $this->newPriceFrom ? $this->planVersion : $this->billedVersion;
    }

    public function hasCycleToStartOn(DateTimeImmutable $day): bool
    {
        return $this->nextCycleOn <= $day;
    }

    /** The cycle about to start, with the period of the version it is billed by (RN-ASS-050). */
    public function nextCycle(BillingPeriod $period): BillingCycle
    {
        return new BillingCycle($this->nextCycleOn, $period, (int) $this->firstCycleOn->format('j'));
    }

    /** The cycle started, billed or not: it does not come again (RN-ASS-056, CA-ASS-020). */
    public function startCycle(BillingCycle $cycle, int $billedVersion, DateTimeImmutable $now): void
    {
        $this->nextCycleOn = $cycle->nextOn;
        $this->billedVersion = $billedVersion;

        if ($billedVersion === $this->planVersion) {
            $this->newPriceFrom = null;
        }

        $this->updatedAt = $now;
    }

    /** The clinic was told of the block (RN-ASS-061). Not the situation, which comes from the dates (ADR-0013 §3). */
    public function announceDelinquency(DateTimeImmutable $today, DateTimeImmutable $now): void
    {
        $this->delinquencyAnnouncedOn = $today;
        $this->updatedAt = $now;
    }

    /** The end of the block was told (RN-ASS-065): the next one is told again. */
    public function announceReactivation(DateTimeImmutable $now): void
    {
        $this->delinquencyAnnouncedOn = null;
        $this->updatedAt = $now;
    }

    public function delinquencyAnnouncedOn(): ?DateTimeImmutable
    {
        return $this->delinquencyAnnouncedOn;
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

    /** The document whose only trial was this one; null when the account started without a trial (RN-ASS-041). */
    public function trialDocument(): ?string
    {
        return $this->trialDocument;
    }

    public function firstCycleOn(): DateTimeImmutable
    {
        return $this->firstCycleOn;
    }

    public function nextCycleOn(): DateTimeImmutable
    {
        return $this->nextCycleOn;
    }

    public function billedVersion(): int
    {
        return $this->billedVersion;
    }

    public function newPriceFrom(): ?DateTimeImmutable
    {
        return $this->newPriceFrom;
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
