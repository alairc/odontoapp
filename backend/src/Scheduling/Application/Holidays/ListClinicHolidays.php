<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Holidays;

use OdontoApp\Scheduling\Domain\ClinicHoliday;
use OdontoApp\Scheduling\Domain\ClinicHolidayRepository;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * The clinic's own holidays that are not over yet, by start (RN-AGE-040).
 *
 * @phpstan-import-type ClinicHolidayData from HolidayView
 */
#[NoPermissionRequired(reason: 'Every member of the clinic sees every agenda, holidays included (RN-AGE-048, D-062).')]
final readonly class ListClinicHolidays
{
    public function __construct(
        private ClinicHolidayRepository $holidays,
        private Clock $clock,
    ) {}

    /**
     * @return list<ClinicHolidayData>
     */
    public function handle(): array
    {
        return array_map(
            static fn (ClinicHoliday $holiday): array => HolidayView::clinic($holiday),
            $this->holidays->endingFrom(CalendarDate::of($this->clock->today())),
        );
    }
}
