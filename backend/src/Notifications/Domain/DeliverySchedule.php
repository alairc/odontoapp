<?php

declare(strict_types=1);

namespace OdontoApp\Notifications\Domain;

use DateTimeImmutable;

/**
 * Five attempts in six hours (RN-NOT-003): at once, then 5 min, 30 min, 2 h and
 * 6 h after the first. The waits below run from one failure to the next attempt.
 */
final readonly class DeliverySchedule
{
    /** @return DateTimeImmutable|null null when there are no attempts left */
    public static function nextAttempt(int $failedAttempts, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $minutes = match ($failedAttempts) {
            1 => 5,
            2 => 25,
            3 => 90,
            4 => 240,
            default => null,
        };

        return $minutes === null ? null : $now->modify("+{$minutes} minutes");
    }
}
