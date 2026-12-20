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
     * @return list<self>
     */
    public static function active(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $status): bool => $status->isActive()));
    }
}
