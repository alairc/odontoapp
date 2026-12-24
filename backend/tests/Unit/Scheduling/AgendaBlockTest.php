<?php

declare(strict_types=1);

use OdontoApp\Scheduling\Domain\AgendaBlock;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\LocalTime;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\Violated;

/*
 * A one-off block (RN-AGE-022): from one day to another, at some hours or the
 * whole day, and which appointments it meets (RN-AGE-020, RN-AGE-023).
 */

mutates(AgendaBlock::class, CalendarDate::class, LocalTime::class);

beforeEach(function (): void {
    $this->today = new CalendarDate('2026-12-20');
    $this->now = new DateTimeImmutable('2026-12-20 09:00:00', new DateTimeZone('America/Sao_Paulo'));
    $this->create = fn (array $input): AgendaBlock => AgendaBlock::create(
        new Uuid('0193b4c2-0000-7000-8000-000000000001'),
        new Uuid('0193b4c2-0000-7000-8000-000000000002'),
        new Uuid('0193b4c2-0000-7000-8000-000000000003'),
        $input,
        $this->today,
        new Uuid('0193b4c2-0000-7000-8000-000000000004'),
        $this->now,
    );
    $this->at = static fn (string $date, string $start, string $end): AppointmentTime => AppointmentTime::fromInput($date, $start, $end);
});

test('RN-AGE-022: a block at some hours meets the appointments that share time with it, on each day of its range', function (): void {
    $block = ($this->create)(['from' => '2027-01-04', 'to' => '2027-01-06', 'start' => '14:00', 'end' => '16:00', 'reason' => ' Congresso ']);

    expect($block->isAllDay())->toBeFalse()
        ->and($block->reason?->value)->toBe('Congresso')
        ->and($block->covers(($this->at)('2027-01-04', '15:00', '15:30')))->toBeTrue()
        ->and($block->covers(($this->at)('2027-01-06', '13:30', '14:30')))->toBeTrue()
        ->and($block->covers(($this->at)('2027-01-05', '15:59', '16:00')))->toBeTrue()
        ->and($block->covers(($this->at)('2027-01-05', '16:00', '16:30')))->toBeFalse()
        ->and($block->covers(($this->at)('2027-01-05', '13:30', '14:00')))->toBeFalse()
        ->and($block->covers(($this->at)('2027-01-03', '15:00', '15:30')))->toBeFalse()
        ->and($block->covers(($this->at)('2027-01-07', '15:00', '15:30')))->toBeFalse();
});

test('RN-AGE-022: without hours the block takes the whole day; without an end date, only the first one', function (): void {
    $block = ($this->create)(['from' => '2026-12-20', 'to' => '', 'start' => '', 'end' => null]);

    expect($block->isAllDay())->toBeTrue()
        ->and($block->to)->toEqual(new CalendarDate('2026-12-20'))
        ->and($block->start)->toBeNull()
        ->and($block->end)->toBeNull()
        ->and($block->reason)->toBeNull()
        ->and($block->covers(($this->at)('2026-12-20', '00:00', '00:30')))->toBeTrue()
        ->and($block->covers(($this->at)('2026-12-20', '23:00', '23:30')))->toBeTrue()
        ->and($block->covers(($this->at)('2026-12-21', '09:00', '09:30')))->toBeFalse();
});

test('RN-AGE-022: the rules of a block, all at once', function (): void {
    expect(Violated::fields(fn () => ($this->create)(['from' => '2026-12-19', 'to' => '2026-12-18', 'start' => '10:00', 'reason' => str_repeat('r', 301)])))->toBe([
        ['TEXT_TOO_LONG', 'reason'],
        ['BLOCK_HOURS_INCOMPLETE', 'end'],
        ['BLOCK_DATES_INVERTED', 'to'],
        ['BLOCK_IN_PAST', 'from'],
    ])
        ->and(Violated::fields(fn () => ($this->create)(['end' => '10:00'])))->toBe([['DATE_INVALID', 'from'], ['BLOCK_HOURS_INCOMPLETE', 'start']])
        ->and(Violated::fields(fn () => ($this->create)(['from' => '2027-01-04', 'start' => '10:00', 'end' => '10:00'])))->toBe([['BLOCK_END_BEFORE_START', 'end']])
        ->and(Violated::fields(fn () => ($this->create)(['from' => '2027-01-04', 'to' => '2028-01-05'])))->toBe([['BLOCK_TOO_LONG', 'to']])
        ->and(Violated::fields(fn () => ($this->create)(['from' => '2027-01-04', 'to' => '2027-13-01', 'start' => '25:00', 'end' => '10:00'])))->toBe([['DATE_INVALID', 'to'], ['TIME_INVALID', 'start']])
        ->and(($this->create)(['from' => '2027-01-04', 'to' => '2028-01-04'])->to)->toEqual(new CalendarDate('2028-01-04'))
        ->and(($this->create)(['from' => '2026-12-20', 'start' => '09:59', 'end' => '10:00'])->end)->toEqual(new LocalTime('10:00'));
});

test('RN-AGE-022: days of the calendar count, move and start at the clinic\'s midnight', function (): void {
    $day = new CalendarDate('2027-01-04');

    expect($day->daysUntil(new CalendarDate('2028-01-04')))->toBe(365)
        ->and($day->daysUntil(new CalendarDate('2027-01-01')))->toBe(-3)
        ->and($day->addDays(1))->toEqual(new CalendarDate('2027-01-05'))
        ->and($day->addDays(-4))->toEqual(new CalendarDate('2026-12-31'))
        ->and($day->midnight(new DateTimeZone('America/Sao_Paulo')))->toEqual(new DateTimeImmutable('2027-01-04 03:00:00+00:00'))
        ->and(LocalTime::ofMinutes(0)->value())->toBe('00:00')
        ->and(LocalTime::ofMinutes(1439)->value())->toBe('23:59')
        ->and(LocalTime::ofMinutes(615))->toEqual(new LocalTime('10:15'));
});
