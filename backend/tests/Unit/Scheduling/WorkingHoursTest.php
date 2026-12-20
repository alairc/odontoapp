<?php

declare(strict_types=1);

use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\LocalTime;
use OdontoApp\Scheduling\Domain\ValueObject\SlotDuration;
use OdontoApp\Scheduling\Domain\ValueObject\WeeklyBlock;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingDay;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;
use OdontoApp\Scheduling\Domain\Weekday;
use OdontoApp\Shared\Domain\Error\DomainException;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Scheduling\GridInput;

/*
 * The grid of an agenda (RN-AGE-002, RN-AGE-003, RN-AGE-006, RN-AGE-021): days
 * of attendance with their own hours, the slot length and the weekly blocks,
 * every time on a multiple of the slot.
 */

mutates(WorkingHours::class, WorkingDay::class, WeeklyBlock::class, LocalTime::class, SlotDuration::class, CalendarDate::class, Weekday::class);

test('RN-AGE-002: the default grid is Monday to Friday, 08:00 to 19:00, in slots of 30 minutes, nothing blocked', function (): void {
    $grid = WorkingHours::defaults();

    expect($grid->slot->minutes)->toBe(30)
        ->and(array_map(static fn (WorkingDay $day): array => [$day->weekday->value, $day->start->value(), $day->end->value()], $grid->days()))
        ->toBe([[1, '08:00', '19:00'], [2, '08:00', '19:00'], [3, '08:00', '19:00'], [4, '08:00', '19:00'], [5, '08:00', '19:00']])
        ->and($grid->weeklyBlocks())->toBe([])
        ->and($grid->day(Weekday::Saturday))->toBeNull();
});

test('RN-AGE-006: Saturday and Sunday may be days of attendance, each with its own hours', function (): void {
    $grid = WorkingHours::fromInput(GridInput::of(['days' => [
        ['weekday' => 7, 'start' => '09:00', 'end' => '13:00'],
        ['weekday' => 1, 'start' => '08:00', 'end' => '19:00'],
        ['weekday' => 6, 'start' => '08:00', 'end' => '12:00'],
    ]]));

    expect(array_map(static fn (WorkingDay $day): int => $day->weekday->value, $grid->days()))->toBe([1, 6, 7])
        ->and($grid->day(Weekday::Saturday)?->end->value())->toBe('12:00')
        ->and($grid->day(Weekday::Sunday)?->start->value())->toBe('09:00')
        ->and($grid->day(Weekday::Tuesday))->toBeNull();
});

test('RN-AGE-002: the slot lasts 15, 30 or 60 minutes', function (int $minutes, bool $valid): void {
    $build = static fn (): WorkingHours => WorkingHours::fromInput(GridInput::of(['slot_minutes' => $minutes, 'days' => [['weekday' => 1, 'start' => '08:00', 'end' => '12:00']]]));

    if ($valid) {
        expect($build()->slot->minutes)->toBe($minutes);

        return;
    }

    expect(Violated::fields($build))->toBe([['SLOT_DURATION_INVALID', 'slot_minutes']]);
})->with([[15, true], [30, true], [60, true], [0, false], [20, false], [45, false], [90, false]]);

test('RN-AGE-003: every time of the grid falls on a multiple of the slot, counted from midnight', function (): void {
    $fields = Violated::fields(static fn (): WorkingHours => WorkingHours::fromInput(GridInput::of([
        'slot_minutes' => 60,
        'days' => [['weekday' => 1, 'start' => '08:30', 'end' => '12:00'], ['weekday' => 2, 'start' => '08:00', 'end' => '12:15']],
        'weekly_blocks' => [['weekday' => 2, 'start' => '10:30']],
    ])));

    expect($fields)->toBe([['TIME_OFF_SLOT', 'days.0.start'], ['TIME_OFF_SLOT', 'days.1.end'], ['TIME_OFF_SLOT', 'weekly_blocks.0.start']]);
});

test('RN-GER-008: every broken field of the grid comes back at once', function (): void {
    $fields = Violated::fields(static fn (): WorkingHours => WorkingHours::fromInput([
        'slot_minutes' => 30,
        'days' => [
            ['weekday' => 8, 'start' => '8h', 'end' => '12:00'],
            ['weekday' => 2, 'start' => '14:00', 'end' => '13:00'],
            ['weekday' => 3, 'start' => '08:00', 'end' => '12:00'],
            ['weekday' => 3, 'start' => '13:00', 'end' => '18:00'],
            ['weekday' => null, 'start' => null, 'end' => '24:00'],
        ],
        'weekly_blocks' => [['weekday' => 4, 'start' => '12:00'], ['weekday' => 0, 'start' => '12:00']],
    ]));

    expect($fields)->toBe([['WEEKDAY_INVALID', 'days.0.weekday'], ['TIME_INVALID', 'days.0.start'], ['WORKING_DAY_END_BEFORE_START', 'days.1.end'], ['WEEKDAY_DUPLICATED', 'days.3.weekday'], ['WEEKDAY_INVALID', 'days.4.weekday'], ['TIME_INVALID', 'days.4.start'], ['TIME_INVALID', 'days.4.end'], ['BLOCK_OUTSIDE_WORKING_HOURS', 'weekly_blocks.0.start'], ['WEEKDAY_INVALID', 'weekly_blocks.1.weekday']]);
});

test('RN-AGE-006: a grid has at least one day of attendance', function (): void {
    expect(Violated::fields(static fn (): WorkingHours => WorkingHours::fromInput(GridInput::of(['days' => []]))))
        ->toBe([['WORKING_DAYS_REQUIRED', 'days']]);
});

test('RN-AGE-021: a weekly block is one slot inside the hours of its day, kept once and in order', function (): void {
    $grid = WorkingHours::fromInput(GridInput::of(['weekly_blocks' => [
        ['weekday' => 6, 'start' => '11:30'],
        ['weekday' => 1, 'start' => '12:30'],
        ['weekday' => 1, 'start' => '12:00'],
        ['weekday' => 1, 'start' => '12:00'],
    ]]));

    expect(array_map(static fn (WeeklyBlock $block): string => $block->key(), $grid->weeklyBlocks()))->toBe(['1@12:00', '1@12:30', '6@11:30']);
});

test('RN-AGE-021: a weekly block outside the hours of its day, or on a day off, is refused', function (string $weekdayStart): void {
    [$weekday, $start] = explode(' ', $weekdayStart);

    expect(Violated::fields(static fn (): WorkingHours => WorkingHours::fromInput(GridInput::of(['weekly_blocks' => [['weekday' => (int) $weekday, 'start' => $start]]]))))
        ->toBe([['BLOCK_OUTSIDE_WORKING_HOURS', 'weekly_blocks.0.start']]);
})->with(['1 07:30', '1 19:00', '6 12:00', '2 10:00']);

test('RN-AGE-021: the first and the last slot of the day may be blocked', function (): void {
    $grid = WorkingHours::fromInput(GridInput::of(['weekly_blocks' => [['weekday' => 6, 'start' => '08:00'], ['weekday' => 6, 'start' => '11:30']]]));

    expect(count($grid->weeklyBlocks()))->toBe(2);
});

test('RN-AGE-004: a working day covers an interval only up to its exclusive end', function (): void {
    $day = new WorkingDay(Weekday::Monday, new LocalTime('08:00'), new LocalTime('12:00'));

    expect($day->covers(new LocalTime('08:00'), 30))->toBeTrue()
        ->and($day->covers(new LocalTime('11:30'), 30))->toBeTrue()
        ->and($day->covers(new LocalTime('11:45'), 30))->toBeFalse()
        ->and($day->covers(new LocalTime('07:45'), 30))->toBeFalse()
        ->and(static fn () => new WorkingDay(Weekday::Monday, new LocalTime('12:00'), new LocalTime('12:00')))->toThrow(InvalidArgumentException::class);
});

test('RN-AGE-002: times are "HH:MM" from 00:00 to 23:59', function (string $value, ?int $minutes): void {
    if ($minutes === null) {
        expect(static fn () => new LocalTime($value))->toThrow(DomainException::class, 'Informe um horário no formato HH:MM.');

        return;
    }

    $time = new LocalTime($value);
    expect($time->minutes)->toBe($minutes)->and($time->value())->toBe($value);
})->with([
    ['00:00', 0], ['08:05', 485], ['19:30', 1170], ['23:59', 1439],
    ['24:00', null], ['8:00', null], ['08:60', null], ['0800', null], ['', null], [' 08:00', null], ['08:00 ', null],
]);

test('RN-AGE-002: times compare by the minute of the day', function (): void {
    $eight = new LocalTime('08:00');

    expect($eight->isBefore(new LocalTime('08:01')))->toBeTrue()
        ->and($eight->isBefore(new LocalTime('08:00')))->toBeFalse()
        ->and($eight->equals(new LocalTime('08:00')))->toBeTrue()
        ->and($eight->equals(new LocalTime('08:30')))->toBeFalse();
});

test('RN-AGE-007: a calendar day is a real date written as YYYY-MM-DD', function (): void {
    expect((new CalendarDate('2028-02-29'))->value)->toBe('2028-02-29')
        ->and(CalendarDate::of(new DateTimeImmutable('2026-12-20 23:30:00', new DateTimeZone('America/Sao_Paulo')))->value)->toBe('2026-12-20')
        ->and((new CalendarDate('2026-12-19'))->isBefore(new CalendarDate('2026-12-20')))->toBeTrue()
        ->and((new CalendarDate('2026-12-20'))->isBefore(new CalendarDate('2026-12-20')))->toBeFalse()
        ->and((new CalendarDate('2026-12-20'))->equals(new CalendarDate('2026-12-20')))->toBeTrue();

    foreach (['2027-02-29', '2026-13-01', '20/12/2026', '2026-12-1', ''] as $invalid) {
        expect(static fn () => new CalendarDate($invalid))->toThrow(DomainException::class, 'Informe uma data válida.');
    }
});

test('RN-AGE-041: the week starts on Monday (ISO numbering)', function (): void {
    expect(Weekday::of(new DateTimeImmutable('2026-12-21'))->value)->toBe(1)
        ->and(Weekday::of(new DateTimeImmutable('2026-12-20')))->toBe(Weekday::Sunday);
});

test('RN-AGE-044: the weekly blocks of a day come as ranges, consecutive slots joined, in order', function (): void {
    $grid = WorkingHours::fromInput(GridInput::of(['weekly_blocks' => [
        ['weekday' => 1, 'start' => '17:00'],
        ['weekday' => 1, 'start' => '12:30'],
        ['weekday' => 1, 'start' => '12:00'],
        ['weekday' => 1, 'start' => '13:00'],
        ['weekday' => 6, 'start' => '09:00'],
    ]]));
    $ranges = static fn (Weekday $weekday): array => array_map(static fn (array $range): array => [$range[0]->value(), $range[1]->value()], $grid->weeklyBlockRanges($weekday));

    expect($ranges(Weekday::Monday))->toBe([['12:00', '13:30'], ['17:00', '17:30']])
        ->and($ranges(Weekday::Saturday))->toBe([['09:00', '09:30']])
        ->and($ranges(Weekday::Tuesday))->toBe([]);
});
