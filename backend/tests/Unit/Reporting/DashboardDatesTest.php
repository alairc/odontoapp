<?php

declare(strict_types=1);

use OdontoApp\Reporting\Domain\DashboardDates;

/* The days the dashboard counts (RN-REL-001, RN-REL-005, CA-REL-007). */

mutates(DashboardDates::class);

/**
 * @return array<string, string>
 */
function dashboardDays(string $today): array
{
    $dates = new DashboardDates(new DateTimeImmutable($today, new DateTimeZone('America/Sao_Paulo')));

    return array_map(static fn (DateTimeImmutable $date): string => $date->format('Y-m-d H:i'), [
        'today' => $dates->today,
        'month' => $dates->monthStart(),
        'previous_from' => $dates->previousMonthStart(),
        'previous_to' => $dates->previousMonthEnd(),
        'next_from' => $dates->nextDaysStart(),
        'next_to' => $dates->nextDaysEnd(),
        'last_seen' => $dates->lastSeenUntil(),
    ]);
}

test('RN-REL-005: the next 7 days start tomorrow, and the month before is compared up to the same day', function (): void {
    expect(dashboardDays('2026-12-27 15:40'))->toBe([
        'today' => '2026-12-27 00:00',
        'month' => '2026-12-01 00:00',
        'previous_from' => '2026-11-01 00:00',
        'previous_to' => '2026-11-27 00:00',
        'next_from' => '2026-12-28 00:00',
        'next_to' => '2027-01-03 00:00',
        'last_seen' => '2026-06-27 00:00',
    ]);
});

test('RN-REL-005: a shorter month is taken up to its last day, across the year too', function (string $today, string $previousFrom, string $previousTo, string $lastSeen): void {
    expect(dashboardDays($today))->toMatchArray([
        'previous_from' => "{$previousFrom} 00:00",
        'previous_to' => "{$previousTo} 00:00",
        'last_seen' => "{$lastSeen} 00:00",
    ]);
})->with([
    'day 31 after a month of 30' => ['2026-12-31', '2026-11-01', '2026-11-30', '2026-06-30'],
    'end of March' => ['2027-03-31', '2027-02-01', '2027-02-28', '2026-09-30'],
    'leap year' => ['2028-03-30', '2028-02-01', '2028-02-29', '2027-09-30'],
    'January' => ['2027-01-15', '2026-12-01', '2026-12-15', '2026-07-15'],
    'day 1' => ['2027-03-01', '2027-02-01', '2027-02-01', '2026-09-01'],
]);
