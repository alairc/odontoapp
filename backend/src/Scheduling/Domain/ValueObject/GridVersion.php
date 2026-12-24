<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain\ValueObject;

/** The grid of an agenda in force from a day on, until the next version starts (RN-AGE-007, RN-AGE-021). */
final readonly class GridVersion
{
    public function __construct(
        public CalendarDate $effectiveFrom,
        public WorkingHours $workingHours,
    ) {}
}
