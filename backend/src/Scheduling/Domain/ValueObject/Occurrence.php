<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain\ValueObject;

/**
 * One date of a repetition, counted from 1 (the first is the date asked for).
 * A monthly repetition from the 31st has no date in a month without it: the
 * occurrence keeps its place and its month, with no date (RN-AGE-017).
 */
final readonly class Occurrence
{
    public function __construct(
        public int $position,
        public string $month,
        public ?CalendarDate $date,
    ) {}
}
