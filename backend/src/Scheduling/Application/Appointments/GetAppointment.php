<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * One appointment of the clinic. An appointment of another clinic is not
 * found (ADR-0004).
 *
 * @phpstan-import-type AppointmentData from AppointmentView
 */
#[NoPermissionRequired(reason: 'Every member of the clinic sees every agenda (RN-AGE-048, D-062).')]
final readonly class GetAppointment
{
    public function __construct(private AppointmentRepository $appointments) {}

    /**
     * @return AppointmentData
     *
     * @throws DomainException APPOINTMENT_NOT_FOUND
     */
    public function handle(Uuid $appointmentId): array
    {
        $appointment = $this->appointments->find($appointmentId)
            ?? throw DomainException::notFound('APPOINTMENT_NOT_FOUND', 'Agendamento não encontrado.');

        return AppointmentView::of($appointment);
    }
}
