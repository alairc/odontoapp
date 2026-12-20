<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Scheduling\Domain\AgendaRepository;
use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentKind;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\ValueObject\WorkingHours;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Reads a booking form, collecting every broken field (RN-GER-008): kind, day
 * and times on the slots of the grid (RN-AGE-003, RN-AGE-005), an active
 * patient for a treatment (RN-AGE-011), a description for a commitment
 * (RN-AGE-012), the note (RN-AGE-015). A single booking and a repeated one
 * read the same form.
 */
final readonly class AppointmentForm
{
    public function __construct(
        private AgendaRepository $agendas,
        private ClinicPatients $patients,
    ) {}

    /** The draft, or null when a field is broken (the violations say which). */
    public function read(ScheduleAppointmentCommand $command, Violations $violations): ?AppointmentDraft
    {
        $kind = AppointmentKind::tryFrom((string) $command->kind);

        if ($kind === null) {
            $violations->add(new Violation('APPOINTMENT_KIND_INVALID', 'Escolha atendimento ou compromisso.', 'kind'));
        }

        $time = $violations->collectAll(static fn (): AppointmentTime => AppointmentTime::fromInput($command->date, $command->start, $command->end));

        foreach ($time === null ? [] : $this->gridOn($command->professionalId, $time->date)->offSlotViolations($time) as $offSlot) {
            $violations->add($offSlot);
        }

        $patientId = $kind === AppointmentKind::Treatment ? $this->patient($command->patientId, $violations) : null;
        $description = $kind === AppointmentKind::Commitment
            ? $violations->collect('description', static fn (): FreeText => new FreeText((string) $command->description, Appointment::TEXT_MAX_LENGTH))
            : null;
        $note = $violations->collect('note', static fn (): ?FreeText => FreeText::optional($command->note, Appointment::TEXT_MAX_LENGTH));

        if ($kind === null || $time === null || ! $violations->isEmpty()) {
            return null;
        }

        return new AppointmentDraft($command->professionalId, $kind, $time, $patientId, $description, $note);
    }

    /** The grid in force on the day: the agenda's version, or the default grid before its first change (T-159). */
    public function gridOn(Uuid $professionalId, CalendarDate $date): WorkingHours
    {
        return $this->agendas->findByProfessional($professionalId)?->workingHoursOn($date) ?? WorkingHours::defaults();
    }

    /** An active patient of the clinic (RN-AGE-011); a removed one or one of another clinic is not found. */
    private function patient(?string $patientId, Violations $violations): ?Uuid
    {
        if ($patientId === null || trim($patientId) === '') {
            $violations->add(new Violation('PATIENT_REQUIRED', 'Escolha o paciente.', 'patient_id'));

            return null;
        }

        $id = $violations->collect('patient_id', static fn (): Uuid => new Uuid($patientId));

        if ($id !== null && ! $this->patients->isActivePatient($id)) {
            $violations->add(new Violation('PATIENT_NOT_FOUND', 'Escolha um paciente ativo da clínica.', 'patient_id'));

            return null;
        }

        return $id;
    }
}
