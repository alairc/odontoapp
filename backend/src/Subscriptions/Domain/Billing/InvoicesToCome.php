<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Billing;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;
use OdontoApp\Subscriptions\Domain\ValueObject\BillingCycle;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanTerms;

/**
 * The invoices a subscription still has to receive, for the expected revenue
 * (RN-BKO-030, D-095): the cycles that the routine will issue (RN-ASS-050),
 * with the price of the day each one starts (RN-ASS-005).
 */
final readonly class InvoicesToCome
{
    /**
     * @param  DateTimeImmutable|null  $newPriceFrom  the cycles before this day keep the billed terms; null when there are none
     */
    public function __construct(
        private DateTimeImmutable $nextCycleOn,
        private int $billingDay,
        private PlanTerms $terms,
        private PlanTerms $billedTerms,
        private ?DateTimeImmutable $newPriceFrom,
    ) {}

    /**
     * What falls due from today until the day given, that one included. A cycle
     * the routine is late with is issued today.
     *
     * @param  DateTimeImmutable  $today  midnight UTC, like every day here (TrialPeriod::day)
     */
    public function dueUntil(DateTimeImmutable $lastDay, DateTimeImmutable $today): Money
    {
        $total = Money::zero();
        $startsOn = $this->nextCycleOn;

        while (max($startsOn, $today)->modify('+'.Invoice::DAYS_TO_PAY.' days') <= $lastDay) {
            $terms = $this->newPriceFrom === null || $startsOn >= $this->newPriceFrom ? $this->terms : $this->billedTerms;
            $total = $total->add($terms->price);
            $startsOn = (new BillingCycle($startsOn, $terms->period, $this->billingDay))->nextOn;
        }

        return $total;
    }
}
