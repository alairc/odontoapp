<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Holidays;

use OdontoApp\Scheduling\Domain\ClinicHoliday;
use OdontoApp\Scheduling\Domain\ClinicHolidayRepository;
use OdontoApp\Scheduling\Domain\NationalHolidays;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\Holiday;

/**
 * The holidays of the current clinic, day by day (RN-AGE-040, D-061): the
 * national ones, worked out by the system and only a warning, and the
 * clinic's own. On a day with both, the national one comes first.
 */
final readonly class HolidayCalendar
{
    public function __construct(private ClinicHolidayRepository $holidays) {}

    /**
     * @return list<Holiday>
     */
    public function on(CalendarDate $date): array
    {
        return $this->between($date, $date);
    }

    /**
     * Every holiday from one day to the other, both included, by date.
     *
     * @return list<Holiday>
     */
    public function between(CalendarDate $from, CalendarDate $to): array
    {
        $own = $this->holidays->overlapping($from, $to);
        $days = [];

        for ($date = $from; ! $to->isBefore($date); $date = $date->addDays(1)) {
            $national = NationalHolidays::on($date);

            if ($national !== null) {
                $days[] = new Holiday($date, $national, Holiday::NATIONAL, false);
            }

            foreach ($own as $holiday) {
                if ($holiday->includes($date)) {
                    $days[] = new Holiday($date, $holiday->name->value, Holiday::CLINIC, $holiday->blocksAgenda, $holiday->id);
                }
            }
        }

        return $days;
    }

    /**
     * The clinic's own holidays that block the agenda on the day.
     *
     * @return list<ClinicHoliday>
     */
    public function blockingOn(CalendarDate $date): array
    {
        return array_values(array_filter($this->holidays->overlapping($date, $date), static fn (ClinicHoliday $holiday): bool => $holiday->blocksAgenda));
    }
}
