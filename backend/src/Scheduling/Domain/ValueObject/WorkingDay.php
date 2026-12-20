<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain\ValueObject;

use InvalidArgumentException;
use OdontoApp\Scheduling\Domain\Weekday;

/** A day of the week the professional attends, with its own start and end (RN-AGE-006); the end is exclusive (RN-AGE-004). */
final readonly class WorkingDay
{
    public function __construct(
        public Weekday $weekday,
        public LocalTime $start,
        public LocalTime $end,
    ) {
        if (! $start->isBefore($end)) {
            throw new InvalidArgumentException('A working day ends after it starts.');
        }
    }

    /** The interval [start, start + minutes) lies inside the working day. */
    public function covers(LocalTime $start, int $minutes): bool
    {
        return $start->minutes >= $this->start->minutes && $start->minutes + $minutes <= $this->end->minutes;
    }
}
