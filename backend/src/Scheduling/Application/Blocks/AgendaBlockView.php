<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Blocks;

use OdontoApp\Scheduling\Domain\AgendaBlock;

/**
 * A one-off block as the API shows it; start and end are null for the whole day.
 *
 * @phpstan-type AgendaBlockData array{
 *     id: string,
 *     professional_id: string,
 *     from: string,
 *     to: string,
 *     start: string|null,
 *     end: string|null,
 *     reason: string|null,
 * }
 */
final readonly class AgendaBlockView
{
    /**
     * @return AgendaBlockData
     */
    public static function of(AgendaBlock $block): array
    {
        return [
            'id' => $block->id->value,
            'professional_id' => $block->professionalId->value,
            'from' => $block->from->value,
            'to' => $block->to->value,
            'start' => $block->start?->value(),
            'end' => $block->end?->value(),
            'reason' => $block->reason?->value,
        ];
    }
}
