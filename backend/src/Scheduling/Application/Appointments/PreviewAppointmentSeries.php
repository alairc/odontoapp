<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Scheduling\Application\WorkingHours\ProfessionalAgendas;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * The preview of a repeated booking, before the user confirms (RN-AGE-017,
 * CA-AGE-011): each date, free or skipped with the reasons, the warnings to
 * confirm and the holidays that only warn. A commitment's preview marks the
 * conflicts that keep the whole series from being booked (RN-AGE-012). Nothing
 * is stored. It asks schedule.manage, as the booking it prepares (RN-AGE-048).
 *
 * @phpstan-type SeriesPreviewData array{dates: list<array<string, mixed>>, to_book: int, bookable: bool}
 */
#[RequiresPermission(Permissions::SCHEDULE_MANAGE)]
final readonly class PreviewAppointmentSeries
{
    public function __construct(
        private Authorizer $authorizer,
        private ProfessionalAgendas $professionals,
        private AppointmentSeries $series,
    ) {}

    /**
     * @return SeriesPreviewData
     *
     * @throws DomainException FORBIDDEN, PROFESSIONAL_NOT_FOUND or VALIDATION_FAILED
     */
    public function handle(AppointmentSeriesCommand $command): array
    {
        $this->authorizer->check($command->booking->actor, new Permission(Permissions::SCHEDULE_MANAGE));
        $this->professionals->assertHasAgenda($command->booking->professionalId);

        $plan = $this->series->plan($command);
        $free = count($plan->withStatus(SeriesDate::FREE));

        return [
            'dates' => array_map(static fn (SeriesDate $date): array => $date->toArray(), $plan->dates),
            'to_book' => $free,
            'bookable' => $free > 0 && $plan->withStatus(SeriesDate::CONFLICT) === [],
        ];
    }
}
