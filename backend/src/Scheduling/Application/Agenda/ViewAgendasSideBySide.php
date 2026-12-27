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
 * One day of several professionals, side by side, in the order chosen
 * (RN-AGE-046, CA-AGE-013, T-179): each column follows its own grid, blocks
 * and holidays, so a time outside one professional's hours is closed only in
 * that column. From 1 to 10 professionals; one repeated counts once. A
 * professional without an agenda (collaborator, removed, of another clinic)
 * is not found (RN-AGE-047, ADR-0004).
 *
 * @phpstan-import-type AgendaDayData from AgendaDays
 */
#[NoPermissionRequired(reason: 'Every member of the clinic sees every agenda (RN-AGE-048, D-062).')]
final readonly class ViewAgendasSideBySide
{
    public const int MAX_PROFESSIONALS = 10;

    public function __construct(
        private ProfessionalAgendas $professionals,
        private AgendaDays $days,
        private AgendaPatientAlerts $alerts,
        private Clock $clock,
    ) {}

    /**
     * @param  list<string>  $professionalIds
     * @return array{today: string, date: string, columns: list<array{professional_id: string, day: AgendaDayData}>, patient_alerts: array<string, list<string>>|null}
     *
     * @throws DomainException VALIDATION_FAILED (date, professionals) or PROFESSIONAL_NOT_FOUND
     */
    public function handle(Actor $actor, array $professionalIds, ?string $date): array
    {
        $violations = new Violations;
        $day = $violations->collect('date', static fn (): CalendarDate => new CalendarDate((string) $date));
        $ids = [];

        foreach ($professionalIds as $index => $value) {
            $id = $violations->collect("professionals.{$index}", static fn (): Uuid => new Uuid($value));

            if ($id !== null) {
                $ids[$id->value] = $id;
            }
        }

        if ($professionalIds === []) {
            $violations->add(new Violation('PROFESSIONALS_REQUIRED', 'Escolha ao menos um profissional.', 'professionals'));
        } elseif (count($ids) > self::MAX_PROFESSIONALS) {
            $violations->add(new Violation('PROFESSIONALS_TOO_MANY', 'Escolha no máximo '.self::MAX_PROFESSIONALS.' profissionais.', 'professionals'));
        }

        $violations->throwIfAny();

        $ids = array_values($ids);

        foreach ($ids as $id) {
            $this->professionals->assertHasAgenda($id);
        }

        /** @var CalendarDate $day */
        $agendas = $this->days->of($ids, $day, $day);

        return [
            'today' => CalendarDate::of($this->clock->now())->value,
            'date' => $day->value,
            'columns' => array_map(
                static fn (Uuid $id, array $days): array => ['professional_id' => $id->value, 'day' => $days[0]],
                $ids,
                $agendas,
            ),
            'patient_alerts' => $this->alerts->ofDays($actor, array_merge(...$agendas)),
        ];
    }
}
