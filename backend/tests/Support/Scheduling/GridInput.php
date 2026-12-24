<?php

declare(strict_types=1);

namespace Tests\Support\Scheduling;

/** Input of a grid of agenda for the tests: Monday 08:00–19:00 and Saturday 08:00–12:00, slots of 30 minutes. */
final class GridInput
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array{slot_minutes: int, days: list<array{weekday: int|null, start: string|null, end: string|null}>, weekly_blocks: list<array{weekday: int|null, start: string|null}>}
     */
    public static function of(array $overrides = []): array
    {
        /** @var array{slot_minutes: int, days: list<array{weekday: int|null, start: string|null, end: string|null}>, weekly_blocks: list<array{weekday: int|null, start: string|null}>} */
        return [
            'slot_minutes' => 30,
            'days' => [
                ['weekday' => 1, 'start' => '08:00', 'end' => '19:00'],
                ['weekday' => 6, 'start' => '08:00', 'end' => '12:00'],
            ],
            'weekly_blocks' => [],
            ...$overrides,
        ];
    }
}
