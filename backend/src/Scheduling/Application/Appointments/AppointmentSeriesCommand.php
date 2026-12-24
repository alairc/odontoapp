<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

/**
 * A repeated booking: the booking form for the first date and how it repeats.
 * A treatment gives every and times (RN-AGE-017) and may leave dates out of
 * the preview; a commitment gives the last day (RN-AGE-012).
 */
final readonly class AppointmentSeriesCommand
{
    /**
     * @param  list<string>  $except  dates of the preview the user unchecked
     */
    public function __construct(
        public ScheduleAppointmentCommand $booking,
        public ?string $every = null,
        public ?int $times = null,
        public ?string $until = null,
        public array $except = [],
    ) {}
}
