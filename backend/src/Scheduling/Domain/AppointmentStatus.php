<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

/**
 * Status of an appointment (RN-AGE-030). Cancelled and missed free the time
 * (RN-AGE-032); every other status keeps it taken (RN-AGE-010).
 */
enum AppointmentStatus: string
{
    case Scheduled = 'scheduled';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case Missed = 'missed';
    case Attended = 'attended';

    /** The appointment takes its time on the agenda (RN-AGE-010). */
    public function isActive(): bool
    {
        return $this !== self::Cancelled && $this !== self::Missed;
    }

    /**
     * The transitions of RN-AGE-030. The conditions of some of them (the time is
     * free, the appointment started, the same day with a reason) are checked by
     * the aggregate and the use case.
     */
    public function canBecome(self $to): bool
    {
        return in_array($to, match ($this) {
            self::Scheduled => [self::Confirmed, self::Cancelled, self::Missed, self::Attended],
            self::Confirmed => [self::Scheduled, self::Cancelled, self::Missed, self::Attended],
            self::Cancelled, self::Missed => [self::Scheduled],
            self::Attended => [self::Confirmed],
        }, true);
    }

    /**
     * @return list<self>
     */
    public static function active(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $status): bool => $status->isActive()));
    }
}
