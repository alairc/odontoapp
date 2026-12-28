<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Domain;

use DateTimeImmutable;

/** Whole months from a day: the same day, or the last one of a shorter month. */
final class CalendarMonths
{
    /** The days from the first to the last, both included, fit in the months ("Y-m-d"). */
    public static function hold(string $first, string $last, int $months): bool
    {
        return $last < self::shift(new DateTimeImmutable($first), $months)->format('Y-m-d');
    }

    public static function shift(DateTimeImmutable $day, int $months): DateTimeImmutable
    {
        $month = $day->modify('first day of this month')->modify(sprintf('%+d months', $months));

        return $month->setDate(
            (int) $month->format('Y'),
            (int) $month->format('n'),
            min((int) $day->format('j'), (int) $month->format('t')),
        );
    }
}
