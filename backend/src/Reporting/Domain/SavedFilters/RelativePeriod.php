<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Domain\SavedFilters;

use DateTimeImmutable;

/** A period that moves with the day the report is opened (RN-REL-026), on the clinic's calendar. */
enum RelativePeriod: string
{
    case CurrentMonth = 'current_month';
    case PreviousMonth = 'previous_month';
    case Last30Days = 'last_30_days';

    /**
     * The first and the last day, "Y-m-d", both included: whole months, or 30
     * days ending today.
     *
     * @return array{from: string, to: string}
     */
    public function days(DateTimeImmutable $today): array
    {
        [$from, $to] = match ($this) {
            self::CurrentMonth => [$today->modify('first day of this month'), $today->modify('last day of this month')],
            self::PreviousMonth => [$today->modify('first day of last month'), $today->modify('last day of last month')],
            self::Last30Days => [$today->modify('-29 days'), $today],
        };

        return ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')];
    }
}
