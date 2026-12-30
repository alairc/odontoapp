<?php

declare(strict_types=1);

use OdontoApp\Reporting\Domain\CalendarMonths;

/* Calendar months of the reports (RN-REL-022, RN-REL-023). */

mutates(CalendarMonths::class);

test('RN-REL-022: N months back is the same day, or the last one of a shorter month', function (string $day, int $months, string $expected): void {
    expect(CalendarMonths::shift(new DateTimeImmutable($day), $months)->format('Y-m-d'))->toBe($expected);
})->with([
    ['2026-12-27', -6, '2026-06-27'],
    ['2026-12-31', -6, '2026-06-30'],
    ['2028-03-31', -1, '2028-02-29'],
    ['2026-12-27', -24, '2024-12-27'],
    ['2026-12-31', 2, '2027-02-28'],
]);

test('RN-REL-023: a period holds up to 12 months, both ends included', function (string $from, string $last, string $tooLate): void {
    expect(CalendarMonths::hold($from, $last, 12))->toBeTrue()
        ->and(CalendarMonths::hold($from, $tooLate, 12))->toBeFalse();
})->with([
    'a calendar year' => ['2026-01-01', '2026-12-31', '2027-01-01'],
    'from the middle' => ['2026-03-15', '2027-03-14', '2027-03-15'],
    'from a 29 February' => ['2028-02-29', '2029-02-27', '2029-02-28'],
]);
