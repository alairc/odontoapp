<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Domain\ValueObject;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * Date of birth (RN-PAC-006): a calendar date, never after the clinic's today.
 * The age is computed from it and never typed.
 */
final readonly class BirthDate
{
    public const int ADULT_AGE = 18;

    /** "Y-m-d". */
    public string $value;

    /**
     * @param  DateTimeImmutable  $today  the clinic's today (Clock::today)
     */
    public function __construct(string $value, DateTimeImmutable $today)
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw DomainException::businessRule('BIRTH_DATE_INVALID', 'Data de nascimento inválida.');
        }

        if ($value > $today->format('Y-m-d')) {
            throw DomainException::businessRule('BIRTH_DATE_IN_FUTURE', 'A data de nascimento não pode ser futura.');
        }

        $this->value = $value;
    }

    /** Full years on the given day (RN-PAC-006). */
    public function ageOn(DateTimeImmutable $today): int
    {
        [$year, $month, $day] = array_map('intval', explode('-', $this->value));
        [$todayYear, $todayMonth, $todayDay] = array_map('intval', explode('-', $today->format('Y-m-d')));
        $age = $todayYear - $year;

        return ($todayMonth < $month || ($todayMonth === $month && $todayDay < $day)) ? $age - 1 : $age;
    }

    /** Under 18 on the given day (RN-PAC-011). */
    public function isMinorOn(DateTimeImmutable $today): bool
    {
        return $this->ageOn($today) < self::ADULT_AGE;
    }
}
