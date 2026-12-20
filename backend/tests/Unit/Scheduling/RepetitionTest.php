<?php

declare(strict_types=1);

use OdontoApp\Scheduling\Domain\RepetitionInterval;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\Occurrence;
use OdontoApp\Scheduling\Domain\ValueObject\Repetition;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;

/*
 * The dates of a repeated booking: a treatment every week, 2 or 4 weeks or
 * month (RN-AGE-017), a commitment every day up to a last day (RN-AGE-012).
 */

mutates(Repetition::class, RepetitionInterval::class, CalendarDate::class);

beforeEach(function (): void {
    $this->dates = static fn (Repetition $repetition, string $first): array => array_map(
        static fn (Occurrence $occurrence): array => [$occurrence->position, $occurrence->month, $occurrence->date?->value],
        $repetition->occurrences(new CalendarDate($first)),
    );
    $this->violations = static function (callable $make): array {
        try {
            $make();
        } catch (DomainException $error) {
            return array_map(static fn (Violation $violation): array => [$violation->code, $violation->field], $error->violations);
        }

        return [];
    };
});

test('RN-AGE-017: every week, every 2 or 4 weeks, counting the first date', function (): void {
    expect(($this->dates)(Repetition::ofTreatment('week', 3), '2027-01-04'))->toBe([
        [1, '2027-01', '2027-01-04'],
        [2, '2027-01', '2027-01-11'],
        [3, '2027-01', '2027-01-18'],
    ])->and(($this->dates)(Repetition::ofTreatment('2_weeks', 2), '2027-01-04'))->toBe([
        [1, '2027-01', '2027-01-04'],
        [2, '2027-01', '2027-01-18'],
    ])->and(($this->dates)(Repetition::ofTreatment('4_weeks', 6), '2027-01-04'))->toBe([
        [1, '2027-01', '2027-01-04'],
        [2, '2027-02', '2027-02-01'],
        [3, '2027-03', '2027-03-01'],
        [4, '2027-03', '2027-03-29'],
        [5, '2027-04', '2027-04-26'],
        [6, '2027-05', '2027-05-24'],
    ]);
});

test('RN-AGE-017: every month on the same day; a month without that day keeps its place, with no date', function (): void {
    expect(($this->dates)(Repetition::ofTreatment('month', 5), '2027-10-31'))->toBe([
        [1, '2027-10', '2027-10-31'],
        [2, '2027-11', null],
        [3, '2027-12', '2027-12-31'],
        [4, '2028-01', '2028-01-31'],
        [5, '2028-02', null],
    ])->and(($this->dates)(Repetition::ofTreatment('month', 3), '2027-12-29'))->toBe([
        [1, '2027-12', '2027-12-29'],
        [2, '2028-01', '2028-01-29'],
        [3, '2028-02', '2028-02-29'],
    ]);
});

test('RN-AGE-017: from 2 to 12 times, with one of the four intervals', function (): void {
    expect(count(Repetition::ofTreatment('week', 12)->occurrences(new CalendarDate('2027-01-04'))))->toBe(12)
        ->and(($this->violations)(static fn () => Repetition::ofTreatment('week', 13)))->toBe([['REPEAT_TIMES_INVALID', 'times']])
        ->and(($this->violations)(static fn () => Repetition::ofTreatment('week', 1)))->toBe([['REPEAT_TIMES_INVALID', 'times']])
        ->and(($this->violations)(static fn () => Repetition::ofTreatment('week', null)))->toBe([['REPEAT_TIMES_INVALID', 'times']])
        ->and(($this->violations)(static fn () => Repetition::ofTreatment('day', 2)))->toBe([['REPEAT_INTERVAL_INVALID', 'every']])
        ->and(($this->violations)(static fn () => Repetition::ofTreatment(null, 0)))->toBe([['REPEAT_INTERVAL_INVALID', 'every'], ['REPEAT_TIMES_INVALID', 'times']]);
});

test('RN-AGE-012: a commitment repeats every day up to the last day, at most a year ahead', function (): void {
    expect(($this->dates)(Repetition::dailyUntil('2027-01-08', new CalendarDate('2027-01-04')), '2027-01-04'))->toBe([
        [1, '2027-01', '2027-01-04'],
        [2, '2027-01', '2027-01-05'],
        [3, '2027-01', '2027-01-06'],
        [4, '2027-01', '2027-01-07'],
        [5, '2027-01', '2027-01-08'],
    ])->and(count(Repetition::dailyUntil('2028-01-04', new CalendarDate('2027-01-04'))->occurrences(new CalendarDate('2027-01-04'))))->toBe(366);

    $first = new CalendarDate('2027-01-04');
    expect(($this->violations)(static fn () => Repetition::dailyUntil('2027-01-04', $first)))->toBe([['REPEAT_UNTIL_NOT_AFTER_DATE', 'until']])
        ->and(($this->violations)(static fn () => Repetition::dailyUntil('2027-01-03', $first)))->toBe([['REPEAT_UNTIL_NOT_AFTER_DATE', 'until']])
        ->and(($this->violations)(static fn () => Repetition::dailyUntil('2028-01-05', $first)))->toBe([['REPEAT_UNTIL_TOO_FAR', 'until']])
        ->and(($this->violations)(static fn () => Repetition::dailyUntil('08/01/2027', $first)))->toBe([['DATE_INVALID', 'until']])
        ->and(($this->violations)(static fn () => Repetition::dailyUntil(null, $first)))->toBe([['DATE_INVALID', 'until']]);
});

test('RN-AGE-017: the same day some months later, across years', function (): void {
    $date = new CalendarDate('2027-01-31');

    expect($date->sameDayMonthsLater(0)?->value)->toBe('2027-01-31')
        ->and($date->sameDayMonthsLater(1))->toBeNull()
        ->and($date->sameDayMonthsLater(12)?->value)->toBe('2028-01-31')
        ->and($date->sameDayMonthsLater(13)?->value)->toBeNull()
        ->and((new CalendarDate('2027-11-15'))->sameDayMonthsLater(2)?->value)->toBe('2028-01-15')
        ->and($date->month())->toBe('2027-01')
        ->and($date->dayOfMonth())->toBe(31)
        ->and((new CalendarDate('2027-01-05'))->dayOfMonth())->toBe(5);
});
