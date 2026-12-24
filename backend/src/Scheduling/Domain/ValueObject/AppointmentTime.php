<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain\ValueObject;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;

/**
 * When an appointment happens: one day and a start and end on the clinic's
 * clock. It begins and ends on the same day (RN-AGE-005), and the end is
 * exclusive (RN-AGE-004): 09:00–10:00 takes the slots of 09:00 and 09:30.
 */
final readonly class AppointmentTime
{
    public function __construct(
        public CalendarDate $date,
        public LocalTime $start,
        public LocalTime $end,
    ) {
        if (! $start->isBefore($end)) {
            throw new InvalidArgumentException('An appointment ends after it starts.');
        }
    }

    /**
     * @throws DomainException VALIDATION_FAILED with every broken field (date, start, end)
     */
    public static function fromInput(?string $date, ?string $start, ?string $end): self
    {
        $violations = new Violations;
        $day = $violations->collect('date', static fn (): CalendarDate => new CalendarDate((string) $date));
        $from = $violations->collect('start', static fn (): LocalTime => new LocalTime((string) $start));
        $to = $violations->collect('end', static fn (): LocalTime => new LocalTime((string) $end));

        if ($from !== null && $to !== null && ! $from->isBefore($to)) {
            $violations->add(new Violation('APPOINTMENT_END_BEFORE_START', 'O fim do agendamento vem depois do início.', 'end'));
        }

        $violations->throwIfAny();

        /** @var CalendarDate $day */
        /** @var LocalTime $from */
        /** @var LocalTime $to */
        return new self($day, $from, $to);
    }

    /** Length of the appointment, in minutes. */
    public function minutes(): int
    {
        return $this->end->minutes - $this->start->minutes;
    }

    /** The interval [start, end) shares at least one minute with [from, from + minutes). */
    public function overlaps(LocalTime $from, int $minutes): bool
    {
        return $this->start->minutes < $from->minutes + $minutes && $from->minutes < $this->end->minutes;
    }

    public function startsAt(DateTimeZone $timeZone): DateTimeImmutable
    {
        return self::instant($this->date, $this->start, $timeZone);
    }

    public function endsAt(DateTimeZone $timeZone): DateTimeImmutable
    {
        return self::instant($this->date, $this->end, $timeZone);
    }

    /** The day and times of a stored interval, read on the clinic's clock. */
    public static function between(DateTimeImmutable $startsAt, DateTimeImmutable $endsAt, DateTimeZone $timeZone): self
    {
        $start = $startsAt->setTimezone($timeZone);
        $end = $endsAt->setTimezone($timeZone);

        return new self(CalendarDate::of($start), new LocalTime($start->format('H:i')), new LocalTime($end->format('H:i')));
    }

    private static function instant(CalendarDate $date, LocalTime $time, DateTimeZone $timeZone): DateTimeImmutable
    {
        $instant = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "{$date->value} {$time->value()}", $timeZone);

        if ($instant === false) {
            throw new InvalidArgumentException('A valid date and time always make an instant.');
        }

        return $instant;
    }
}
