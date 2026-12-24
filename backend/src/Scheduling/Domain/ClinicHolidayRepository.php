<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The clinic's own holidays (RN-AGE-040, D-061), always of the current tenant (ADR-0004). */
interface ClinicHolidayRepository
{
    public function add(ClinicHoliday $holiday): void;

    /**
     * @throws DomainException HOLIDAY_NOT_FOUND, also for a holiday of another clinic (ADR-0004)
     */
    public function get(Uuid $id): ClinicHoliday;

    public function remove(ClinicHoliday $holiday): void;

    /**
     * The holidays with some day in [from, to], by start.
     *
     * @return list<ClinicHoliday>
     */
    public function overlapping(CalendarDate $from, CalendarDate $to): array;

    /**
     * The holidays that end on the day or later, by start.
     *
     * @return list<ClinicHoliday>
     */
    public function endingFrom(CalendarDate $day): array;
}
