<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\SavedFilters;

use OdontoApp\Reporting\Domain\SavedFilters\SavedFilter;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * A saved filter ready to open its report today (RN-REL-026): `filters` go to
 * the report's route as they are, with the relative period already in dates.
 *
 * @phpstan-type SavedFilterData array{id: string, report: string, name: string, orientation: string, period: string|null, filters: array<string, string|int>, dropped: list<string>}
 */
final readonly class SavedFilterView
{
    public function __construct(
        private LivingCriteria $living,
        private Clock $clock,
    ) {}

    /**
     * @return SavedFilterData
     */
    public function of(SavedFilter $filter): array
    {
        $criteria = $filter->criteria();

        return [
            'id' => $filter->id()->value,
            'report' => $filter->report()->value,
            'name' => $filter->name()->value,
            'orientation' => $filter->orientation()->value,
            'period' => $criteria->period?->value,
            ...$this->living->of([...$criteria->values, ...($criteria->period?->days($this->clock->today()) ?? [])]),
        ];
    }
}
