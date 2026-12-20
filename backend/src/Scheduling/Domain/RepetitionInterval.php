<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

/**
 * How often a booking repeats: a treatment every week, every 2 or 4 weeks or
 * every month on the same day (RN-AGE-017); a commitment every day up to a
 * last day (RN-AGE-012).
 */
enum RepetitionInterval: string
{
    case Daily = 'day';
    case Weekly = 'week';
    case EveryTwoWeeks = '2_weeks';
    case EveryFourWeeks = '4_weeks';
    case Monthly = 'month';

    /** Days between two dates; null for the monthly one, which keeps the day of the month. */
    public function days(): ?int
    {
        return match ($this) {
            self::Daily => 1,
            self::Weekly => 7,
            self::EveryTwoWeeks => 14,
            self::EveryFourWeeks => 28,
            self::Monthly => null,
        };
    }
}
