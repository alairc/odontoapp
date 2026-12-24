<?php

declare(strict_types=1);

use OdontoApp\Scheduling\Domain\ClinicHoliday;
use OdontoApp\Scheduling\Domain\NationalHolidays;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\Violated;

/*
 * Holidays (RN-AGE-040, D-061): the national ones worked out by the system
 * and the clinic's own, which may close the agenda.
 */

mutates(NationalHolidays::class, ClinicHoliday::class);

beforeEach(function (): void {
    $this->create = static fn (array $input): ClinicHoliday => ClinicHoliday::create(
        new Uuid('0193b4c2-0000-7000-8000-000000000001'),
        new Uuid('0193b4c2-0000-7000-8000-000000000002'),
        $input,
        new CalendarDate('2026-12-20'),
        new Uuid('0193b4c2-0000-7000-8000-000000000004'),
        new DateTimeImmutable('2026-12-20 09:00:00', new DateTimeZone('America/Sao_Paulo')),
    );
    $this->national = static fn (string $date): ?string => NationalHolidays::on(new CalendarDate($date));
});

test('RN-AGE-040: the fixed national holidays of any year (D-061)', function (): void {
    expect(($this->national)('2027-01-01'))->toBe('Confraternização Universal')
        ->and(($this->national)('2031-04-21'))->toBe('Tiradentes')
        ->and(($this->national)('2027-05-01'))->toBe('Dia do Trabalho')
        ->and(($this->national)('2027-09-07'))->toBe('Independência do Brasil')
        ->and(($this->national)('2027-10-12'))->toBe('Nossa Senhora Aparecida')
        ->and(($this->national)('2027-11-02'))->toBe('Finados')
        ->and(($this->national)('2027-11-15'))->toBe('Proclamação da República')
        ->and(($this->national)('2024-11-20'))->toBe('Dia Nacional de Zumbi e da Consciência Negra')
        ->and(($this->national)('2023-11-20'))->toBeNull()
        ->and(($this->national)('2026-12-25'))->toBe('Natal')
        ->and(($this->national)('2026-12-24'))->toBeNull()
        ->and(($this->national)('2027-02-09'))->toBeNull();
});

test('RN-AGE-040: Good Friday is two days before Easter; on Tiradentes the fixed name stays (D-061)', function (): void {
    expect(NationalHolidays::goodFriday(2024))->toEqual(new CalendarDate('2024-03-29'))
        ->and(NationalHolidays::goodFriday(2025))->toEqual(new CalendarDate('2025-04-18'))
        ->and(NationalHolidays::goodFriday(2026))->toEqual(new CalendarDate('2026-04-03'))
        ->and(NationalHolidays::goodFriday(2027))->toEqual(new CalendarDate('2027-03-26'))
        ->and(NationalHolidays::goodFriday(2008))->toEqual(new CalendarDate('2008-03-21'))
        ->and(NationalHolidays::goodFriday(1943))->toEqual(new CalendarDate('1943-04-23'))
        ->and(NationalHolidays::goodFriday(2038))->toEqual(new CalendarDate('2038-04-23'))
        ->and(NationalHolidays::goodFriday(2100))->toEqual(new CalendarDate('2100-03-26'))
        ->and(array_map(static fn (int $year): string => NationalHolidays::goodFriday($year)->value, [1583, 1600, 1700, 1734, 1800, 1818, 1900, 1954, 1981, 2049, 2076, 2200, 2285, 2400, 2500, 2600, 2700, 2900, 3000, 3400, 4099]))->toBe([
            '1583-04-08', '1600-03-31', '1700-04-09', '1734-04-23', '1800-04-11', '1818-03-20', '1900-04-13',
            '1954-04-16', '1981-04-17', '2049-04-16', '2076-04-17', '2200-04-04', '2285-03-20', '2400-04-14',
            '2500-04-16', '2600-03-21', '2700-03-30', '2900-04-09', '3000-04-11', '3400-04-04', '4099-04-17',
        ])
        ->and(($this->national)('2027-03-26'))->toBe('Sexta-feira Santa')
        ->and(($this->national)('2027-03-25'))->toBeNull()
        ->and(($this->national)('2000-04-21'))->toBe('Tiradentes');
});

test('RN-AGE-040: a clinic holiday covers its days and closes the agenda only when it says so', function (): void {
    $recess = ($this->create)(['from' => '2026-12-28', 'to' => '2026-12-30', 'name' => '  Recesso   de fim de ano ', 'blocks_agenda' => true]);
    $warning = ($this->create)(['from' => '2027-01-20', 'to' => '', 'name' => 'São Sebastião']);
    $at = static fn (string $date): AppointmentTime => AppointmentTime::fromInput($date, '09:00', '09:30');

    expect($recess->name->value)->toBe('Recesso de fim de ano')
        ->and($recess->blocksAgenda)->toBeTrue()
        ->and($recess->includes(new CalendarDate('2026-12-28')))->toBeTrue()
        ->and($recess->includes(new CalendarDate('2026-12-30')))->toBeTrue()
        ->and($recess->includes(new CalendarDate('2026-12-27')))->toBeFalse()
        ->and($recess->includes(new CalendarDate('2026-12-31')))->toBeFalse()
        ->and($recess->blocks($at('2026-12-29')))->toBeTrue()
        ->and($recess->blocks($at('2026-12-31')))->toBeFalse()
        ->and($warning->to)->toEqual(new CalendarDate('2027-01-20'))
        ->and($warning->blocksAgenda)->toBeFalse()
        ->and($warning->blocks($at('2027-01-20')))->toBeFalse();
});

test('RN-AGE-040: the rules of a clinic holiday, all at once', function (): void {
    expect(Violated::fields(fn () => ($this->create)(['from' => '2026-12-19', 'to' => '2026-12-18', 'name' => ' '])))->toBe([
        ['TEXT_REQUIRED', 'name'],
        ['HOLIDAY_DATES_INVERTED', 'to'],
        ['HOLIDAY_IN_PAST', 'from'],
    ])
        ->and(Violated::fields(fn () => ($this->create)(['to' => '2027-13-01', 'name' => str_repeat('n', 81)])))->toBe([['DATE_INVALID', 'from'], ['DATE_INVALID', 'to'], ['TEXT_TOO_LONG', 'name']])
        ->and(Violated::fields(fn () => ($this->create)(['from' => '2027-01-04', 'to' => '2028-01-05', 'name' => 'Recesso'])))->toBe([['HOLIDAY_TOO_LONG', 'to']])
        ->and(Violated::error(fn () => ($this->create)(['from' => '2027-01-04', 'to' => '2028-01-05', 'name' => 'Recesso']))->violations[0]->message)->toBe('Um feriado dura no máximo 366 dias.')
        ->and(Violated::fields(fn () => ($this->create)(['from' => '04/01/2027', 'to' => '2027-01-05', 'name' => 'Recesso'])))->toBe([['DATE_INVALID', 'from']])
        ->and(($this->create)(['from' => '2027-01-04', 'to' => '2028-01-04', 'name' => str_repeat('n', 80)])->to)->toEqual(new CalendarDate('2028-01-04'))
        ->and(($this->create)(['from' => '2026-12-20', 'name' => 'Hoje'])->from)->toEqual(new CalendarDate('2026-12-20'));
});
