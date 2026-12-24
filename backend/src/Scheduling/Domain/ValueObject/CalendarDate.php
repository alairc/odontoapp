<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain\ValueObject;

use DateTimeImmutable;
use DateTimeZone;
use OdontoApp\Scheduling\Domain\Weekday;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * A day of the calendar, "YYYY-MM-DD", without time or time zone: the day the
 * clinic sees (its "today" comes from the Clock, RN-GER-003).
 */
final readonly class CalendarDate
{
    public string $value;

    /**
     * @throws DomainException DATE_INVALID
     */
    public function __construct(string $value)
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw DomainException::businessRule('DATE_INVALID', 'Informe uma data válida.');
        }

        $this->value = $value;
    }

    /** The calendar day of an instant, as read on its own time zone (the Clock gives the clinic's). */
    public static function of(DateTimeImmutable $instant): self
    {
        return new self($instant->format('Y-m-d'));
    }

    /** Whole days from this day to the other one (negative when the other comes first). */
    public function daysUntil(self $other): int
    {
        return (int) (new DateTimeImmutable($this->value))->diff(new DateTimeImmutable($other->value))->format('%r%a');
    }

    /** The instant the day starts, on the given time zone (the clinic's). */
    public function midnight(DateTimeZone $timeZone): DateTimeImmutable
    {
        return new DateTimeImmutable($this->value, $timeZone);
    }

    public function addDays(int $days): self
    {
        return new self((new DateTimeImmutable($this->value))->modify("{$days} days")->format('Y-m-d'));
    }

    /**
     * The same day of the month, some months later; null when that month does
     * not have it (the 31st in April, RN-AGE-017).
     */
    public function sameDayMonthsLater(int $months): ?self
    {
        [$year, $month, $day] = array_map('intval', explode('-', $this->value));
        $index = $year * 12 + ($month - 1) + $months;
        $year = intdiv($index, 12);
        $month = $index % 12 + 1;

        return checkdate($month, $day, $year) ? new self(sprintf('%04d-%02d-%02d', $year, $month, $day)) : null;
    }

    /** The month of the day, "YYYY-MM". */
    public function month(): string
    {
        return substr($this->value, 0, 7);
    }

    /** The day of the month, 1 to 31. */
    public function dayOfMonth(): int
    {
        return (int) substr($this->value, 8, 2);
    }

    public function weekday(): Weekday
    {
        return Weekday::of(new DateTimeImmutable($this->value));
    }

    public function isBefore(self $other): bool
    {
        return $this->value < $other->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
