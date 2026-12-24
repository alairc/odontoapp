<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * One appointment of the clinic, with its status history (RN-AGE-034). An
 * appointment of another clinic is not found (ADR-0004). `people` names who
 * changed the status or marked the reminder, removed users too, so that the
 * screen shows "por Juliana Prado" without the key to list users (T-188).
 *
 * @phpstan-import-type AppointmentDetailData from AppointmentView
 */
#[NoPermissionRequired(reason: 'Every member of the clinic sees every agenda (RN-AGE-048, D-062).')]
final readonly class GetAppointment
{
    public function __construct(
        private AppointmentRepository $appointments,
        private ClinicProfessionals $members,
        private Clock $clock,
    ) {}

    /**
     * @return AppointmentDetailData
     *
     * @throws DomainException APPOINTMENT_NOT_FOUND
     */
    public function handle(Uuid $appointmentId): array
    {
        $appointment = $this->appointments->get($appointmentId);
        $data = AppointmentView::of($appointment, $this->clock->timeZone(), $this->appointments->statusHistory($appointmentId));
        $ids = array_values(array_unique([
            ...array_column($data['status_history'], 'changed_by'),
            ...($data['reminder'] === null ? [] : [$data['reminder']['done_by']]),
        ]));

        return [...$data, 'people' => $this->members->names(array_map(static fn (string $id): Uuid => new Uuid($id), $ids))];
    }
}
