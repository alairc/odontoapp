<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Time;

use DateTimeImmutable;
use DateTimeZone;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * The real clock, in a given time zone. The container binds Clock to the
 * TenantClock, which reads the clinic's zone from the TenantContext and
 * delegates to this class.
 */
final readonly class SystemClock implements Clock
{
    private DateTimeZone $timeZone;

    public function __construct(?DateTimeZone $timeZone = null)
    {
        $this->timeZone = $timeZone ?? new DateTimeZone(Clock::DEFAULT_TIME_ZONE);
    }

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', $this->timeZone);
    }

    public function today(): DateTimeImmutable
    {
        return $this->now()->setTime(0, 0);
    }

    public function timeZone(): DateTimeZone
    {
        return $this->timeZone;
    }

    public function inTimeZone(DateTimeZone $timeZone): self
    {
        return new self($timeZone);
    }
}
