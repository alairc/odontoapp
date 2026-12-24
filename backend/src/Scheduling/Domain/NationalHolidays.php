<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;

/**
 * The national holidays, worked out by the system for any year (RN-AGE-040,
 * D-061): the fixed ones of the federal laws (Lei 662/1949, Lei 6.802/1980 and,
 * from 2024, Lei 14.759/2023) and Good Friday, two days before Easter. Carnival
 * and Corpus Christi are optional days, not holidays, and stay out.
 */
final class NationalHolidays
{
    /** @var array<string, string> month-day => name */
    private const array FIXED = [
        '01-01' => 'Confraternização Universal',
        '04-21' => 'Tiradentes',
        '05-01' => 'Dia do Trabalho',
        '09-07' => 'Independência do Brasil',
        '10-12' => 'Nossa Senhora Aparecida',
        '11-02' => 'Finados',
        '11-15' => 'Proclamação da República',
        '11-20' => 'Dia Nacional de Zumbi e da Consciência Negra',
        '12-25' => 'Natal',
    ];

    /** The first year of the Consciência Negra holiday (Lei 14.759/2023). */
    private const int BLACK_CONSCIOUSNESS_SINCE = 2024;

    public const string GOOD_FRIDAY = 'Sexta-feira Santa';

    /** The name of the national holiday on that day, or null. */
    public static function on(CalendarDate $date): ?string
    {
        $year = (int) substr($date->value, 0, 4);
        $monthDay = substr($date->value, 5);

        if ($monthDay === '11-20' && $year < self::BLACK_CONSCIOUSNESS_SINCE) {
            return null;
        }

        if (isset(self::FIXED[$monthDay])) {
            return self::FIXED[$monthDay];
        }

        return $date->equals(self::goodFriday($year)) ? self::GOOD_FRIDAY : null;
    }

    /** Good Friday of the year: Easter Sunday (Meeus/Jones/Butcher, Gregorian calendar) minus two days. */
    public static function goodFriday(int $year): CalendarDate
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return (new CalendarDate(sprintf('%04d-%02d-%02d', $year, $month, $day)))->addDays(-2);
    }
}
