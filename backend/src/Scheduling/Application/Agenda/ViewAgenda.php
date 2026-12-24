<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Agenda;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Scheduling\Application\WorkingHours\ProfessionalAgendas;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * One professional's agenda from one date to another, at most 31 days: the
 * week (Monday to Sunday, the screen shows only the days of attendance) and
 * the day view ask for it (RN-AGE-041, T-179). "today" is the clinic's, for
 * the screen to mark it. `patient_alerts` has the anamnesis alerts of the
 * patients shown, or null for a user without clinical.view (RN-PRO-011,
 * D-076, D-081).
 *
 * @phpstan-import-type AgendaDayData from AgendaDays
 */
#[NoPermissionRequired(reason: 'Every member of the clinic sees every agenda (RN-AGE-048, D-062).')]
final readonly class ViewAgenda
{
    public const int MAX_DAYS = 31;

    public function __construct(
        private ProfessionalAgendas $professionals,
        private AgendaDays $days,
        private AgendaPatientAlerts $alerts,
        private Clock $clock,
    ) {}

    /**
     * @return array{today: string, professional_id: string, days: list<AgendaDayData>, patient_alerts: array<string, list<string>>|null}
     *
     * @throws DomainException PROFESSIONAL_NOT_FOUND or VALIDATION_FAILED (from, to)
     */
    public function handle(Actor $actor, Uuid $professionalId, ?string $from, ?string $to): array
    {
        $this->professionals->assertHasAgenda($professionalId);

        $violations = new Violations;
        $start = $violations->collect('from', static fn (): CalendarDate => new CalendarDate((string) $from));
        $end = $violations->collect('to', static fn (): CalendarDate => new CalendarDate((string) $to));

        if ($start !== null && $end !== null) {
            if ($end->isBefore($start)) {
                $violations->add(new Violation('PERIOD_INVERTED', 'A data final vem depois da inicial.', 'to'));
            } elseif ($start->daysUntil($end) >= self::MAX_DAYS) {
                $violations->add(new Violation('AGENDA_PERIOD_TOO_LONG', 'Veja no máximo '.self::MAX_DAYS.' dias da agenda de cada vez.', 'to'));
            }
        }

        $violations->throwIfAny();

        /** @var CalendarDate $start */
        /** @var CalendarDate $end */
        $days = $this->days->of([$professionalId], $start, $end)[0];

        return [
            'today' => CalendarDate::of($this->clock->now())->value,
            'professional_id' => $professionalId->value,
            'days' => $days,
            'patient_alerts' => $this->alerts->ofDays($actor, $days),
        ];
    }
}
