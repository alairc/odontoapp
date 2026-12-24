<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * A time of day on the clinic's clock, "HH:MM" from 00:00 to 23:59, kept as
 * minutes since midnight. It carries no date and no time zone: the grid of an
 * agenda is local time (RN-AGE-002), applied with the clinic's time zone.
 */
final readonly class LocalTime
{
    public int $minutes;

    /**
     * @throws DomainException TIME_INVALID
     */
    public function __construct(string $value)
    {
        if (preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])$/D', $value, $parts) !== 1) {
            throw DomainException::businessRule('TIME_INVALID', 'Informe um horário no formato HH:MM.');
        }

        $this->minutes = (int) $parts[1] * 60 + (int) $parts[2];
    }

    /** The time that many minutes after midnight, from 0 (00:00) to 1439 (23:59). */
    public static function ofMinutes(int $minutes): self
    {
        return new self(sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60));
    }

    public function value(): string
    {
        return sprintf('%02d:%02d', intdiv($this->minutes, 60), $this->minutes % 60);
    }

    public function isBefore(self $other): bool
    {
        return $this->minutes < $other->minutes;
    }

    public function equals(self $other): bool
    {
        return $this->minutes === $other->minutes;
    }
}
