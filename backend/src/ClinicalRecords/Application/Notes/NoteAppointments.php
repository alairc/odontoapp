<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Notes;

use DateTimeImmutable;
use OdontoApp\ClinicalRecords\Domain\ValueObject\AppointmentLink;
use OdontoApp\ClinicalRecords\Domain\ValueObject\AttendanceDate;
use OdontoApp\Scheduling\Contracts\PatientAppointment;
use OdontoApp\Scheduling\Contracts\PatientAppointments;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The appointments an evolution may be linked to (RN-PRO-006): the active ones
 * (scheduled, confirmed or attended) of the patient on the day of the visit,
 * on the clinic's clock, read through Scheduling's contract (rule 1).
 */
final readonly class NoteAppointments
{
    public function __construct(
        private PatientAppointments $appointments,
        private Clock $clock,
    ) {}

    /**
     * @return list<PatientAppointment> by start
     */
    public function onDay(Uuid $patientId, AttendanceDate $day): array
    {
        $from = new DateTimeImmutable($day->value.' 00:00:00', $this->clock->timeZone());

        return $this->appointments->between($patientId, $from, $from->modify('+1 day'));
    }

    /**
     * @throws DomainException CLINICAL_NOTE_APPOINTMENT_INVALID when it is not one of them
     */
    public function link(Uuid $patientId, AttendanceDate $day, string $appointmentId): AppointmentLink
    {
        foreach ($this->onDay($patientId, $day) as $appointment) {
            if ($appointment->appointmentId->value === $appointmentId) {
                return new AppointmentLink($appointment->appointmentId, $appointment->startsAt);
            }
        }

        throw DomainException::businessRule('CLINICAL_NOTE_APPOINTMENT_INVALID', 'Escolha um agendamento do paciente no dia do atendimento.');
    }
}
