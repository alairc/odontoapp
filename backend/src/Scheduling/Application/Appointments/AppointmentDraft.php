<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentKind;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** A booking form already read: what to book, on which day and times, before the checks of the agenda. */
final readonly class AppointmentDraft
{
    public function __construct(
        public Uuid $professionalId,
        public AppointmentKind $kind,
        public AppointmentTime $time,
        public ?Uuid $patientId,
        public ?FreeText $description,
        public ?FreeText $note,
    ) {}

    /** The same times on another day (RN-AGE-012, RN-AGE-017). */
    public function on(CalendarDate $date): AppointmentTime
    {
        return new AppointmentTime($date, $this->time->start, $this->time->end);
    }

    public function book(Uuid $id, Uuid $clinicId, AppointmentTime $time, DateTimeZone $timeZone, Uuid $by, DateTimeImmutable $now): Appointment
    {
        return $this->patientId !== null
            ? Appointment::scheduleTreatment($id, $clinicId, $this->professionalId, $this->patientId, $time, $this->note, $timeZone, $by, $now)
            : Appointment::scheduleCommitment($id, $clinicId, $this->professionalId, $this->description ?? throw new LogicException('A commitment has a description.'), $time, $this->note, $timeZone, $by, $now);
    }

    /**
     * The audit of a booking, with the warnings the user confirmed (T-164).
     *
     * @param  list<string>  $confirmations
     * @param  array<string, string>  $more
     */
    public function auditEntry(Appointment $appointment, Uuid $by, array $confirmations, array $more = []): AuditEntry
    {
        $time = $appointment->time();

        return new AuditEntry('scheduling.appointment_scheduled', 'scheduling.appointment', $appointment->id(), $by, [
            'professional_id' => $this->professionalId->value,
            'kind' => $this->kind->value,
            'date' => $time->date->value,
            'start' => $time->start->value(),
            'end' => $time->end->value(),
            'confirmations' => implode(',', $confirmations),
            ...$more,
        ]);
    }
}
