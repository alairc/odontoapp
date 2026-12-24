<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain\ValueObject;

use OdontoApp\Scheduling\Domain\Weekday;

/** One slot closed every week, such as lunch on Wednesday at 12:00 (RN-AGE-021). It lasts one slot of the grid. */
final readonly class WeeklyBlock
{
    public function __construct(
        public Weekday $weekday,
        public LocalTime $start,
    ) {}

    public function key(): string
    {
        return $this->weekday->value.'@'.$this->start->value();
    }
}
