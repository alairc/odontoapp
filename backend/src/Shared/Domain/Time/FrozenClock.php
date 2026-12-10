<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\Time;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use InvalidArgumentException;

/**
 * Clock that only moves when told to (ADR-0003 §4): tests set the instant and
 * advance it, never sleep.
 *
 * A text without offset is read in the clinic's time zone, so
 * `new FrozenClock('2026-03-10 23:30', 'America/Manaus')` is 23:30 in Manaus.
 */
final class FrozenClock implements Clock
{
    private DateTimeImmutable $instant;

    private readonly DateTimeZone $timeZone;

    public function __construct(DateTimeImmutable|string $instant, DateTimeZone|string $timeZone = Clock::DEFAULT_TIME_ZONE)
    {
        $this->timeZone = is_string($timeZone) ? self::zone($timeZone) : $timeZone;
        $this->instant = $this->parse($instant);
    }

    public function now(): DateTimeImmutable
    {
        return $this->instant->setTimezone($this->timeZone);
    }

    public function today(): DateTimeImmutable
    {
        return $this->now()->setTime(0, 0);
    }

    public function timeZone(): DateTimeZone
    {
        return $this->timeZone;
    }

    /**
     * A new frozen clock at the same instant; advancing one does not move the other.
     */
    public function inTimeZone(DateTimeZone $timeZone): self
    {
        return new self($this->instant, $timeZone);
    }

    /**
     * Moves forward by an ISO-8601 duration ("PT30M", "P10D") or an interval.
     * Calendar units (days, months) follow the clinic's calendar.
     */
    public function advance(DateInterval|string $interval): void
    {
        $interval = is_string($interval) ? self::interval($interval) : $interval;

        if ($interval->invert === 1) {
            throw new InvalidArgumentException('A frozen clock only moves forward; use setTo() to go back.');
        }

        $this->instant = $this->now()->add($interval);
    }

    public function setTo(DateTimeImmutable|string $instant): void
    {
        $this->instant = $this->parse($instant);
    }

    private function parse(DateTimeImmutable|string $instant): DateTimeImmutable
    {
        if ($instant instanceof DateTimeImmutable) {
            return $instant;
        }

        try {
            return new DateTimeImmutable($instant, $this->timeZone);
        } catch (Exception $error) {
            throw new InvalidArgumentException("Invalid instant for FrozenClock: '{$instant}'.", previous: $error);
        }
    }

    private static function zone(string $name): DateTimeZone
    {
        try {
            return new DateTimeZone($name);
        } catch (Exception $error) {
            throw new InvalidArgumentException("Unknown time zone: '{$name}'.", previous: $error);
        }
    }

    private static function interval(string $duration): DateInterval
    {
        try {
            return new DateInterval($duration);
        } catch (Exception $error) {
            throw new InvalidArgumentException("Invalid ISO-8601 duration: '{$duration}'.", previous: $error);
        }
    }
}
