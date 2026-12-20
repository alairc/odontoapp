<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Holidays;

use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\Holiday;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;

/**
 * The holidays of the clinic day by day, from one date to another (RN-AGE-040):
 * national and the clinic's own, at most 366 days at a time.
 *
 * @phpstan-import-type HolidayDayData from HolidayView
 */
#[NoPermissionRequired(reason: 'Every member of the clinic sees every agenda, holidays included (RN-AGE-048, D-062).')]
final readonly class ListHolidays
{
    public const int MAX_DAYS = 366;

    public function __construct(private HolidayCalendar $calendar) {}

    /**
     * @return list<HolidayDayData>
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public function handle(string $from, string $to): array
    {
        $violations = new Violations;
        $start = $violations->collect('from', static fn (): CalendarDate => new CalendarDate($from));
        $end = $violations->collect('to', static fn (): CalendarDate => new CalendarDate($to));

        if ($start !== null && $end !== null) {
            if ($end->isBefore($start)) {
                $violations->add(new Violation('PERIOD_INVERTED', 'A data final vem depois da inicial.', 'to'));
            } elseif ($start->daysUntil($end) >= self::MAX_DAYS) {
                $violations->add(new Violation('PERIOD_TOO_LONG', 'Consulte no máximo '.self::MAX_DAYS.' dias de cada vez.', 'to'));
            }
        }

        $violations->throwIfAny();

        /** @var CalendarDate $start */
        /** @var CalendarDate $end */
        return array_map(static fn (Holiday $holiday): array => HolidayView::day($holiday), $this->calendar->between($start, $end));
    }
}
