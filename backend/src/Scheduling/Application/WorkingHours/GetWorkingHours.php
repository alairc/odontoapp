<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\WorkingHours;

use OdontoApp\Scheduling\Domain\AgendaRepository;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The grid in force today in a professional's agenda and the changes already
 * scheduled for later days (RN-AGE-007, RN-AGE-021). Without any change, the
 * default grid (RN-AGE-002).
 */
#[NoPermissionRequired(reason: 'Every member of the clinic sees every agenda (RN-AGE-048, D-062).')]
final readonly class GetWorkingHours
{
    public function __construct(
        private ProfessionalAgendas $professionals,
        private AgendaRepository $agendas,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException PROFESSIONAL_NOT_FOUND
     */
    public function handle(Uuid $professionalId): WorkingHoursView
    {
        $this->professionals->assertHasAgenda($professionalId);

        return WorkingHoursView::of(
            $this->agendas->findByProfessional($professionalId),
            CalendarDate::of($this->clock->today()),
        );
    }
}
