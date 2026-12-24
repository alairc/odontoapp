<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Waitlist;

use OdontoApp\Scheduling\Application\WorkingHours\ProfessionalAgendas;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\WaitlistRequest;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The requests on the list that suit a time on a professional's agenda
 * (RN-AGE-051): that professional or any, one of the weekdays or any, and the
 * shift; oldest first. Nobody is told: the reception calls (D-048).
 *
 * @phpstan-import-type WaitlistRequestData from WaitlistRequestView
 */
#[NoPermissionRequired(reason: 'Every member of the clinic sees every agenda and its patients (RN-AGE-048, D-062, T-144); only changing the list asks for schedule.manage.')]
final readonly class MatchWaitlist
{
    public function __construct(
        private ProfessionalAgendas $professionals,
        private WaitlistBoard $board,
        private Clock $clock,
    ) {}

    /**
     * @return list<WaitlistRequestData>
     *
     * @throws DomainException PROFESSIONAL_NOT_FOUND or VALIDATION_FAILED (date, start, end)
     */
    public function handle(Uuid $professionalId, ?string $date, ?string $start, ?string $end): array
    {
        $this->professionals->assertHasAgenda($professionalId);
        $time = AppointmentTime::fromInput($date, $start, $end);
        $snapshot = $this->board->load();
        $today = $this->board->today();
        $timeZone = $this->clock->timeZone();

        return array_map(
            static fn (WaitlistRequest $request): array => WaitlistRequestView::of($request, $snapshot->contacts, $today, $timeZone),
            WaitlistBoard::matching($snapshot, $professionalId, $time),
        );
    }
}
