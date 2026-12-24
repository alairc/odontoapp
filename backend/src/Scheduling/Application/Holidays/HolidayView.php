<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Holidays;

use OdontoApp\Scheduling\Domain\ClinicHoliday;
use OdontoApp\Scheduling\Domain\ValueObject\Holiday;

/**
 * Holidays as the API shows them: one day of the calendar (national or the
 * clinic's), and a holiday of the clinic's own, from one day to another.
 *
 * @phpstan-type HolidayDayData array{
 *     date: string,
 *     name: string,
 *     source: string,
 *     blocks_agenda: bool,
 *     holiday_id: string|null,
 * }
 * @phpstan-type ClinicHolidayData array{
 *     id: string,
 *     from: string,
 *     to: string,
 *     name: string,
 *     blocks_agenda: bool,
 * }
 */
final readonly class HolidayView
{
    /**
     * @return HolidayDayData
     */
    public static function day(Holiday $holiday): array
    {
        return [
            'date' => $holiday->date->value,
            'name' => $holiday->name,
            'source' => $holiday->source,
            'blocks_agenda' => $holiday->blocksAgenda,
            'holiday_id' => $holiday->clinicHolidayId?->value,
        ];
    }

    /**
     * @return ClinicHolidayData
     */
    public static function clinic(ClinicHoliday $holiday): array
    {
        return [
            'id' => $holiday->id->value,
            'from' => $holiday->from->value,
            'to' => $holiday->to->value,
            'name' => $holiday->name->value,
            'blocks_agenda' => $holiday->blocksAgenda,
        ];
    }
}
