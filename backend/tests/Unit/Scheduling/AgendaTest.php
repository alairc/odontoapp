<?php

declare(strict_types=1);

use OdontoApp\Scheduling\Domain\Agenda;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\GridVersion;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Scheduling\GridInput;

/*
 * Versions of the grid of an agenda (RN-AGE-002, RN-AGE-007, RN-AGE-021): a
 * change starts on a chosen day, today or later, and the past keeps its grid.
 */

mutates(Agenda::class, GridVersion::class);

beforeEach(function (): void {
    $this->now = new DateTimeImmutable('2026-12-20 09:00:00', new DateTimeZone('America/Sao_Paulo'));
    $this->today = new CalendarDate('2026-12-20');
    $this->agenda = Agenda::open(
        new Uuid('0193b4c2-0000-7000-8000-000000000001'),
        new Uuid('0193b4c2-0000-7000-8000-000000000002'),
        new Uuid('0193b4c2-0000-7000-8000-000000000003'),
        $this->now,
    );
    $this->hours = static fn (int $slot): WorkingHours => WorkingHours::fromInput(GridInput::of(['slot_minutes' => $slot]));
});

test('RN-AGE-002: before any change, every day follows the default grid', function (): void {
    expect($this->agenda->workingHoursOn(new CalendarDate('2020-01-06')))->toEqual(WorkingHours::defaults())
        ->and($this->agenda->versionOn($this->today))->toBeNull()
        ->and($this->agenda->versions())->toBe([])
        ->and($this->agenda->version())->toBe(0);
});

test('RN-AGE-007: a new grid rules from its first day on; the days before keep the old one', function (): void {
    $this->agenda->changeWorkingHours(($this->hours)(60), new CalendarDate('2027-01-04'), $this->today, $this->now);

    expect($this->agenda->workingHoursOn(new CalendarDate('2027-01-03')))->toEqual(WorkingHours::defaults())
        ->and($this->agenda->workingHoursOn(new CalendarDate('2027-01-04'))->slot->minutes)->toBe(60)
        ->and($this->agenda->workingHoursOn(new CalendarDate('2027-06-01'))->slot->minutes)->toBe(60)
        ->and($this->agenda->versionsAfter($this->today))->toHaveCount(1)
        ->and($this->agenda->versionsAfter(new CalendarDate('2027-01-04')))->toBe([]);
});

test('RN-AGE-021: the change starts today by choice, and never before today', function (): void {
    $this->agenda->changeWorkingHours(($this->hours)(15), $this->today, $this->today, $this->now);
    expect($this->agenda->workingHoursOn($this->today)->slot->minutes)->toBe(15);

    expect(Violated::fields(fn () => $this->agenda->changeWorkingHours(($this->hours)(60), new CalendarDate('2026-12-19'), $this->today, $this->now)))
        ->toBe([['EFFECTIVE_FROM_IN_PAST', 'effective_from']])
        ->and($this->agenda->workingHoursOn($this->today)->slot->minutes)->toBe(15);
});

test('RN-AGE-021: a change replaces the versions that would start on its day or after it, and keeps the earlier ones', function (): void {
    $this->agenda->changeWorkingHours(($this->hours)(15), new CalendarDate('2027-01-04'), $this->today, $this->now);
    $this->agenda->changeWorkingHours(($this->hours)(60), new CalendarDate('2027-02-01'), $this->today, $this->now);
    $this->agenda->changeWorkingHours(($this->hours)(30), new CalendarDate('2027-01-18'), $this->today, $this->now);

    expect(array_map(static fn (GridVersion $v): array => [$v->effectiveFrom->value, $v->workingHours->slot->minutes], $this->agenda->versions()))
        ->toBe([['2027-01-04', 15], ['2027-01-18', 30]]);

    $this->agenda->changeWorkingHours(($this->hours)(60), new CalendarDate('2027-01-04'), $this->today, $this->now);

    expect(array_map(static fn (GridVersion $v): array => [$v->effectiveFrom->value, $v->workingHours->slot->minutes], $this->agenda->versions()))
        ->toBe([['2027-01-04', 60]]);
});

test('RN-AGE-007: the version in force on a day is the latest one started on it or before it', function (): void {
    $later = new DateTimeImmutable('2027-03-01 08:00:00', new DateTimeZone('America/Sao_Paulo'));
    $agenda = Agenda::restore(
        $this->agenda->id(),
        $this->agenda->clinicId(),
        $this->agenda->professionalId(),
        [
            new GridVersion(new CalendarDate('2027-02-01'), ($this->hours)(60)),
            new GridVersion(new CalendarDate('2026-11-02'), ($this->hours)(15)),
        ],
        $later,
        3,
    );

    expect($agenda->versionOn(new CalendarDate('2026-11-01')))->toBeNull()
        ->and($agenda->versionOn(new CalendarDate('2026-11-02'))?->workingHours->slot->minutes)->toBe(15)
        ->and($agenda->versionOn(new CalendarDate('2027-01-31'))?->workingHours->slot->minutes)->toBe(15)
        ->and($agenda->versionOn(new CalendarDate('2027-02-01'))?->workingHours->slot->minutes)->toBe(60)
        ->and($agenda->versions()[0]->effectiveFrom->value)->toBe('2026-11-02')
        ->and($agenda->version())->toBe(3)
        ->and($agenda->updatedAt())->toBe($later);
});

test('RN-AGE-021: two stored versions never start on the same day', function (): void {
    $version = new GridVersion(new CalendarDate('2027-02-01'), ($this->hours)(60));

    expect(fn () => Agenda::restore($this->agenda->id(), $this->agenda->clinicId(), $this->agenda->professionalId(), [$version, $version], $this->now, 1))
        ->toThrow(InvalidArgumentException::class);
});

test('RN-AGE-007: changing the grid records when it changed', function (): void {
    $changedAt = new DateTimeImmutable('2026-12-20 10:15:00', new DateTimeZone('America/Sao_Paulo'));
    $this->agenda->changeWorkingHours(($this->hours)(30), $this->today, $this->today, $changedAt);

    expect($this->agenda->updatedAt())->toBe($changedAt);
});
