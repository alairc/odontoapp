<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Preferences;

use OdontoApp\Scheduling\Domain\AgendaPreferences;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * @phpstan-type AgendaPreferencesData array{view: string, date: string|null, professional_id: string|null, side_by_side: list<string>}
 */
final readonly class AgendaPreferencesView
{
    /**
     * @return AgendaPreferencesData
     */
    public static function of(AgendaPreferences $preferences): array
    {
        return [
            'view' => $preferences->view->value,
            'date' => $preferences->date?->value,
            'professional_id' => $preferences->professionalId?->value,
            'side_by_side' => array_map(static fn (Uuid $id): string => $id->value, $preferences->sideBySide),
        ];
    }
}
