<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\WorkingHours;

use OdontoApp\Scheduling\Domain\Agenda;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\GridVersion;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;

/**
 * The grid in force today and the scheduled ones, as plain data for the screen.
 * effective_from is null while the default grid rules (nobody changed it yet).
 *
 * @phpstan-type GridData array{
 *     effective_from: string|null,
 *     slot_minutes: int,
 *     days: list<array{weekday: int, start: string, end: string}>,
 *     weekly_blocks: list<array{weekday: int, start: string}>,
 * }
 */
final readonly class WorkingHoursView
{
    /**
     * @param  GridData  $current
     * @param  list<GridData>  $scheduled
     */
    private function __construct(
        public array $current,
        public array $scheduled,
    ) {}

    public static function of(?Agenda $agenda, CalendarDate $today): self
    {
        $current = $agenda?->versionOn($today);

        return new self(
            $current === null ? self::grid(null, WorkingHours::defaults()) : self::version($current),
            array_map(self::version(...), $agenda?->versionsAfter($today) ?? []),
        );
    }

    /**
     * @return GridData
     */
    private static function version(GridVersion $version): array
    {
        return self::grid($version->effectiveFrom->value, $version->workingHours);
    }

    /**
     * @return GridData
     */
    private static function grid(?string $effectiveFrom, WorkingHours $hours): array
    {
        $days = [];

        foreach ($hours->days() as $day) {
            $days[] = ['weekday' => $day->weekday->value, 'start' => $day->start->value(), 'end' => $day->end->value()];
        }

        $blocks = [];

        foreach ($hours->weeklyBlocks() as $block) {
            $blocks[] = ['weekday' => $block->weekday->value, 'start' => $block->start->value()];
        }

        return ['effective_from' => $effectiveFrom, 'slot_minutes' => $hours->slot->minutes, 'days' => $days, 'weekly_blocks' => $blocks];
    }
}
