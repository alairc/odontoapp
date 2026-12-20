<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use DateTimeImmutable;

/** Day of the week, ISO-8601 numbering: Monday is 1, Sunday is 7 (the week starts on Monday, RN-AGE-041). */
enum Weekday: int
{
    case Monday = 1;
    case Tuesday = 2;
    case Wednesday = 3;
    case Thursday = 4;
    case Friday = 5;
    case Saturday = 6;
    case Sunday = 7;

    public static function of(DateTimeImmutable $date): self
    {
        return self::from((int) $date->format('N'));
    }
}
