<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Domain;

use DateTimeImmutable;

/**
 * The days the dashboard counts, from today in the clinic (RN-REL-001,
 * RN-REL-005): the month so far, the same stretch of the month before, the
 * next days, and the day until which a patient last seen is due for return.
 */
final readonly class DashboardDates
{
    /** Months without coming back (RN-REL-001, the default of RN-REL-022). */
    public const int RETURN_MONTHS = 6;

    public const int NEXT_DAYS = 7;

    public DateTimeImmutable $today;

    public function __construct(DateTimeImmutable $today)
    {
        $this->today = $today->setTime(0, 0);
    }

    public function monthStart(): DateTimeImmutable
    {
        return $this->today->modify('first day of this month');
    }

    public function previousMonthStart(): DateTimeImmutable
    {
        return $this->monthStart()->modify('-1 month');
    }

    /** The same day of the month before, or its last day when it is shorter. */
    public function previousMonthEnd(): DateTimeImmutable
    {
        return $this->monthsAgo(1);
    }

    /** Tomorrow: what is due today is a number of its own. */
    public function nextDaysStart(): DateTimeImmutable
    {
        return $this->today->modify('+1 day');
    }

    public function nextDaysEnd(): DateTimeImmutable
    {
        return $this->today->modify('+'.self::NEXT_DAYS.' days');
    }

    /** Calendar months: on 12-27, who was last seen until 06-27 (CA-REL-007). */
    public function lastSeenUntil(): DateTimeImmutable
    {
        return $this->monthsAgo(self::RETURN_MONTHS);
    }

    private function monthsAgo(int $months): DateTimeImmutable
    {
        $month = $this->monthStart()->modify("-{$months} months");

        return $month->setDate(
            (int) $month->format('Y'),
            (int) $month->format('n'),
            min((int) $this->today->format('j'), (int) $month->format('t')),
        );
    }
}
