<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Domain;

use DateTimeImmutable;

/** Whole months from a day: the same day, or the last one of a shorter month. */
final class CalendarMonths
{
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
