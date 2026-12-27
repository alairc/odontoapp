<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\ValueObject;

use InvalidArgumentException;

/**
 * The number of a plan (RN-PLA-006, D-087): sequential per clinic and per
 * year of creation, shown as "AAAA-NNN" ("2027-001"); past 999 it simply
 * grows ("2027-1000"). Never reused, not even after a discard.
 */
final readonly class PlanNumber
{
    public function __construct(public int $year, public int $sequence)
    {
        if ($year < 2000 || $year > 9999 || $sequence < 1) {
            throw new InvalidArgumentException("Invalid plan number {$year}-{$sequence}.");
        }
    }

    public function __toString(): string
    {
        return sprintf('%d-%03d', $this->year, $this->sequence);
    }
}
