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
