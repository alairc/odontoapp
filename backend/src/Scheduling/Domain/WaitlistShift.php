<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;

/**
 * The part of the day a waiting patient prefers (RN-AGE-050), cut at noon
 * (D-066): the morning ends by 12:00, the afternoon starts at 12:00 or later.
 */
enum WaitlistShift: string
{
    public const int NOON = 720;

    case Any = 'any';
    case Morning = 'morning';
    case Afternoon = 'afternoon';

    public function fits(AppointmentTime $time): bool
    {
        return match ($this) {
            self::Any => true,
            self::Morning => $time->end->minutes <= self::NOON,
            self::Afternoon => $time->start->minutes >= self::NOON,
        };
    }
}
