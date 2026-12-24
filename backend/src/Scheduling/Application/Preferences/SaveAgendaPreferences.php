<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Preferences;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Scheduling\Application\WorkingHours\ProfessionalAgendas;
use OdontoApp\Scheduling\Domain\AgendaPreferences;
use OdontoApp\Scheduling\Domain\AgendaPreferencesRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * Keeps the user's choices on the agenda, replacing the last ones (RN-AGE-042,
 * RN-AGE-046, T-154): every professional chosen has an agenda in the clinic.
 * Nothing audited: it changes only how the agenda opens for this user.
 *
 * @phpstan-import-type AgendaPreferencesData from AgendaPreferencesView
 */
#[NoPermissionRequired(reason: 'Each user keeps only their own preferences.')]
final readonly class SaveAgendaPreferences
{
    public function __construct(
        private AgendaPreferencesRepository $preferences,
        private ProfessionalAgendas $professionals,
        private TenantContext $tenant,
        private Clock $clock,
    ) {}

    /**
     * @param  array{view?: mixed, date?: mixed, professional_id?: mixed, side_by_side?: mixed}  $input
     * @return AgendaPreferencesData
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, array $input): array
    {
        $preferences = AgendaPreferences::fromInput($input);
        $violations = new Violations;

        if ($preferences->professionalId !== null && ! $this->professionals->hasAgenda($preferences->professionalId)) {
            $violations->add(self::notFound('professional_id'));
        }

        foreach ($preferences->sideBySide as $index => $id) {
            if (! $this->professionals->hasAgenda($id)) {
                $violations->add(self::notFound("side_by_side.{$index}"));
            }
        }

        $violations->throwIfAny();

        $this->preferences->save($this->tenant->clinicId(), $actor->userId, $preferences, $this->clock->now());

        return AgendaPreferencesView::of($preferences);
    }

    private static function notFound(string $field): Violation
    {
        return new Violation('PROFESSIONAL_NOT_FOUND', 'Profissional não encontrado.', $field);
    }
}
