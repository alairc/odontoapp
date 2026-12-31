<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\ValueObject;

use DateTimeImmutable;
use OdontoApp\Subscriptions\Domain\Plan\BillingPeriod;

/**
 * The time an invoice covers (RN-ASS-050): from its first day until the eve of
 * the next cycle. A month without the billing day uses its last one, and the
 * next goes back to it: 31/01, 28/02, 31/03 (CA-ASS-019).
 */
final readonly class BillingCycle
{
    public DateTimeImmutable $endsOn;

    public DateTimeImmutable $nextOn;

    /**
     * @param  DateTimeImmutable  $startsOn  midnight UTC (TrialPeriod::day)
     * @param  int  $billingDay  the day of the first cycle, 1 to 31
     */
    public function __construct(public DateTimeImmutable $startsOn, BillingPeriod $period, int $billingDay)
    {
        $month = $startsOn->modify('first day of this month')->modify($period === BillingPeriod::Yearly ? '+12 months' : '+1 month');

        $this->nextOn = $month->setDate((int) $month->format('Y'), (int) $month->format('n'), min($billingDay, (int) $month->format('t')));
        $this->endsOn = $this->nextOn->modify('-1 day');
    }
}
