<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\Shared\Domain\Error\Reason;

/** Every date of a repeated booking, in order, with what happens to each (T-177). */
final readonly class SeriesPlan
{
    /**
     * @param  list<SeriesDate>  $dates
     */
    public function __construct(
        public AppointmentDraft $draft,
        public array $dates,
    ) {}

    /**
     * @return list<SeriesDate>
     */
    public function withStatus(string $status): array
    {
        return array_values(array_filter($this->dates, static fn (SeriesDate $date): bool => $date->status === $status));
    }

    /**
     * The dates not booked: skipped and left out.
     *
     * @return list<SeriesDate>
     */
    public function notBooked(): array
    {
        return array_values(array_filter($this->dates, static fn (SeriesDate $date): bool => $date->status === SeriesDate::SKIPPED || $date->status === SeriesDate::LEFT_OUT));
    }

    /**
     * Every reason of the given dates, in order.
     *
     * @param  list<SeriesDate>  $dates
     * @return list<Reason>
     */
    public static function reasonsOf(array $dates): array
    {
        return array_merge([], ...array_map(static fn (SeriesDate $date): array => $date->reasons, $dates));
    }

    /**
     * Every warning of the free dates, in order.
     *
     * @return list<Reason>
     */
    public function warnings(): array
    {
        return array_merge([], ...array_map(static fn (SeriesDate $date): array => $date->warnings, $this->withStatus(SeriesDate::FREE)));
    }
}
