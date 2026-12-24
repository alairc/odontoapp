<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Preferences;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Scheduling\Application\WorkingHours\ProfessionalAgendas;
use OdontoApp\Scheduling\Domain\AgendaPreferences;
use OdontoApp\Scheduling\Domain\AgendaPreferencesRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;

/**
 * The user's own choices on the agenda (RN-AGE-042, RN-AGE-046, T-154), or
 * the defaults before the first save. A professional who no longer has an
 * agenda (removed, now a collaborator) drops out of them (RN-AGE-047).
 *
 * @phpstan-import-type AgendaPreferencesData from AgendaPreferencesView
 */
#[NoPermissionRequired(reason: 'Each user reads only their own preferences.')]
final readonly class GetAgendaPreferences
{
    public function __construct(
        private AgendaPreferencesRepository $preferences,
        private ProfessionalAgendas $professionals,
    ) {}

    /**
     * @return AgendaPreferencesData
     */
    public function handle(Actor $actor): array
    {
        $saved = $this->preferences->find($actor->userId) ?? AgendaPreferences::defaults();

        return AgendaPreferencesView::of($saved->keeping($this->professionals->hasAgenda(...)));
    }
}
