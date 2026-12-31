<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The subscription of an account as the backoffice sees it: what it hired and the trial. */
final readonly class AccountSubscription
{
    /**
     * @param  int  $planVersion  the version hired; the plan may have a newer one (RN-ASS-005)
     * @param  DateTimeImmutable  $trialEndsOn  the last day, midnight UTC
     * @param  DateTimeImmutable  $nextCycleOn  the day of the next invoice (RN-ASS-050)
     * @param  DateTimeImmutable|null  $newPriceFrom  until this day the invoices take the billed price; null when it is the one of the version (RN-ASS-005)
     */
    public function __construct(
        public Uuid $clinicId,
        public Uuid $planId,
        public string $planName,
        public int $planVersion,
        public int $currentVersion,
        public int $priceCents,
        public string $billingPeriod,
        public ?int $maxProfessionals,
        public ?int $maxUsers,
        public ?int $maxExamStorageGb,
        public DateTimeImmutable $trialEndsOn,
        public DateTimeImmutable $firstCycleOn,
        public DateTimeImmutable $nextCycleOn,
        public ?DateTimeImmutable $newPriceFrom,
        public int $billedPriceCents,
        public string $billedPeriod,
    ) {}

    /** @param  DateTimeImmutable  $today  in the time zone of the clinic */
    public function inTrialOn(DateTimeImmutable $today): bool
    {
        return $today->format('Y-m-d') <= $this->trialEndsOn->format('Y-m-d');
    }
}
