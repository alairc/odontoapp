<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Infrastructure\Time\SystemClock;

mutates(FrozenClock::class, SystemClock::class);

/*
 * The same UTC instant falls on different days depending on the clinic's time
 * zone (RN-GER-003, ADR-0003 §4). Manaus is UTC-4, São Paulo UTC-3.
 */
dataset('day turnover', [
    '03:30Z: already the 11th in São Paulo, still the 10th in Manaus' => ['2026-03-11T03:30:00Z', 'America/Sao_Paulo', '2026-03-11', '00:30'],
    '03:30Z in Manaus' => ['2026-03-11T03:30:00Z', 'America/Manaus', '2026-03-10', '23:30'],
    '02:59Z: still the 10th in São Paulo' => ['2026-03-11T02:59:59Z', 'America/Sao_Paulo', '2026-03-10', '23:59'],
    '03:00Z: midnight in São Paulo' => ['2026-03-11T03:00:00Z', 'America/Sao_Paulo', '2026-03-11', '00:00'],
    '03:59Z: still the 10th in Manaus' => ['2026-03-11T03:59:59Z', 'America/Manaus', '2026-03-10', '23:59'],
    '04:00Z: midnight in Manaus' => ['2026-03-11T04:00:00Z', 'America/Manaus', '2026-03-11', '00:00'],
    'year turnover in São Paulo' => ['2027-01-01T02:30:00Z', 'America/Sao_Paulo', '2026-12-31', '23:30'],
    'year turnover, already 2027 in São Paulo' => ['2027-01-01T03:30:00Z', 'America/Sao_Paulo', '2027-01-01', '00:30'],
    'year turnover, still 2026 in Manaus' => ['2027-01-01T03:30:00Z', 'America/Manaus', '2026-12-31', '23:30'],
]);

test('RN-GER-003: "today" follows the clinic time zone at the day turnover', function (string $utc, string $zone, string $day, string $time): void {
    $clock = new FrozenClock($utc, $zone);

    expect($clock->now()->format('Y-m-d'))->toBe($day)
        ->and($clock->now()->format('H:i'))->toBe($time)
        ->and($clock->now()->getTimezone()->getName())->toBe($zone)
        ->and($clock->today()->format('Y-m-d H:i:s'))->toBe("{$day} 00:00:00")
        ->and($clock->today()->getTimezone()->getName())->toBe($zone)
        ->and($clock->now()->getTimestamp())->toBe((new DateTimeImmutable($utc))->getTimestamp());
})->with('day turnover');

test('RN-GER-003: the same instant read in Manaus and São Paulo is one hour apart on the wall clock', function (): void {
    $saoPaulo = new FrozenClock('2026-03-11T03:30:00Z', 'America/Sao_Paulo');
    $manaus = $saoPaulo->inTimeZone(new DateTimeZone('America/Manaus'));

    expect($manaus)->toBeInstanceOf(FrozenClock::class)
        ->and($manaus->now()->getTimestamp())->toBe($saoPaulo->now()->getTimestamp())
        ->and($manaus->today()->format('Y-m-d'))->toBe('2026-03-10')
        ->and($saoPaulo->today()->format('Y-m-d'))->toBe('2026-03-11')
        ->and($manaus->timeZone()->getName())->toBe('America/Manaus')
        ->and($saoPaulo->timeZone()->getName())->toBe('America/Sao_Paulo');
});

test('RN-GER-003: the default time zone is America/Sao_Paulo', function (): void {
    expect(Clock::DEFAULT_TIME_ZONE)->toBe('America/Sao_Paulo')
        ->and((new FrozenClock('2026-01-01T12:00:00Z'))->timeZone()->getName())->toBe('America/Sao_Paulo')
        ->and((new SystemClock)->timeZone()->getName())->toBe('America/Sao_Paulo');
});

test('ADR-0003: a text without offset is read in the clinic time zone', function (): void {
    $clock = new FrozenClock('2026-03-10 23:30', 'America/Manaus');

    expect($clock->now()->format(DATE_ATOM))->toBe('2026-03-10T23:30:00-04:00')
        ->and($clock->inTimeZone(new DateTimeZone('UTC'))->now()->format(DATE_ATOM))->toBe('2026-03-11T03:30:00+00:00');
});

test('ADR-0003: a frozen clock accepts a DateTimeImmutable and a DateTimeZone', function (): void {
    $clock = new FrozenClock(new DateTimeImmutable('2026-05-01T15:00:00Z'), new DateTimeZone('America/Manaus'));

    expect($clock->now()->format(DATE_ATOM))->toBe('2026-05-01T11:00:00-04:00');
});

test('ADR-0003: a frozen clock does not move by itself', function (): void {
    $clock = new FrozenClock('2026-05-01T15:00:00Z');
    $first = $clock->now();

    expect($clock->now())->toEqual($first)
        ->and($clock->now())->toEqual($first);
});

test('ADR-0003: advancing moves the clock forward; calendar days follow the clinic calendar', function (): void {
    $clock = new FrozenClock('2026-03-10 23:30', 'America/Manaus');

    $clock->advance('PT30M');
    expect($clock->now()->format('Y-m-d H:i'))->toBe('2026-03-11 00:00');

    $clock->advance(new DateInterval('P10D'));
    expect($clock->now()->format('Y-m-d H:i'))->toBe('2026-03-21 00:00');

    $clock->advance('P1M');
    expect($clock->now()->format('Y-m-d H:i'))->toBe('2026-04-21 00:00')
        ->and($clock->now()->getTimezone()->getName())->toBe('America/Manaus');
});

test('ADR-0003: advancing one clock does not move the copy in another time zone', function (): void {
    $clock = new FrozenClock('2026-03-10T12:00:00Z');
    $copy = $clock->inTimeZone(new DateTimeZone('America/Manaus'));

    $clock->advance('P1D');

    expect($copy->now()->format('Y-m-d'))->toBe('2026-03-10')
        ->and($clock->now()->format('Y-m-d'))->toBe('2026-03-11');
});

test('ADR-0003: a frozen clock never goes back by advance(); setTo() moves it anywhere', function (): void {
    $clock = new FrozenClock('2026-03-10T12:00:00Z');
    $back = new DateInterval('P1D');
    $back->invert = 1;

    expect(fn () => $clock->advance($back))->toThrow(InvalidArgumentException::class, 'only moves forward');

    $clock->setTo('2025-01-01 08:00');
    expect($clock->now()->format('Y-m-d H:i'))->toBe('2025-01-01 08:00');

    $clock->setTo(new DateTimeImmutable('2024-06-01T00:00:00Z'));
    expect($clock->now()->format(DATE_ATOM))->toBe('2024-05-31T21:00:00-03:00');
});

test('ADR-0003: invalid input to a frozen clock fails loudly', function (Closure $make, string $message): void {
    expect($make)->toThrow(InvalidArgumentException::class, $message);
})->with([
    'instant' => [fn () => new FrozenClock('not a date'), "Invalid instant for FrozenClock: 'not a date'"],
    'time zone' => [fn () => new FrozenClock('2026-01-01', 'Mars/Olympus'), "Unknown time zone: 'Mars/Olympus'"],
    'duration' => [fn () => (new FrozenClock('2026-01-01'))->advance('10 days'), "Invalid ISO-8601 duration: '10 days'"],
]);

test('RN-GER-003: the system clock reads the real time in the clinic time zone', function (): void {
    $before = (new DateTimeImmutable)->getTimestamp();
    $clock = new SystemClock(new DateTimeZone('America/Manaus'));
    $now = $clock->now();
    $after = (new DateTimeImmutable)->getTimestamp();

    expect($now->getTimestamp())->toBeGreaterThanOrEqual($before)->toBeLessThanOrEqual($after)
        ->and($now->getTimezone()->getName())->toBe('America/Manaus')
        ->and($clock->today()->format('H:i:s'))->toBe('00:00:00')
        ->and($clock->today()->getTimezone()->getName())->toBe('America/Manaus')
        ->and($clock->timeZone()->getName())->toBe('America/Manaus');

    $other = $clock->inTimeZone(new DateTimeZone('America/Sao_Paulo'));
    expect($other)->toBeInstanceOf(SystemClock::class)
        ->and($other->timeZone()->getName())->toBe('America/Sao_Paulo')
        ->and($other->now()->getTimezone()->getName())->toBe('America/Sao_Paulo');
});
