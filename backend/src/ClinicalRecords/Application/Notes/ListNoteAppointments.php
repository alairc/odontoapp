<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Notes;

use DateTimeInterface;
use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\ValueObject\AttendanceDate;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Scheduling\Contracts\PatientAppointment;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The appointments of the patient on a day, to link the new evolution to one
 * of them (RN-PRO-006), with clinical.write.
 *
 * @phpstan-type NoteAppointmentData array{id: string, starts_at: string, ends_at: string, status: string, professional_id: string, professional_name: string|null}
 */
#[RequiresPermission(Permissions::CLINICAL_WRITE)]
final readonly class ListNoteAppointments
{
    public function __construct(
        private Authorizer $authorizer,
        private ClinicalNotesDesk $desk,
        private NoteAppointments $appointments,
        private ClinicProfessionals $professionals,
        private Clock $clock,
    ) {}

    /**
     * @return list<NoteAppointmentData>
     *
     * @throws DomainException FORBIDDEN, PATIENT_NOT_FOUND or VALIDATION_FAILED for the day
     */
    public function handle(Actor $actor, Uuid $patientId, ?string $date): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_WRITE));

        $this->desk->assertActivePatient($patientId);

        $violations = new Violations;
        $today = $this->desk->today();
        $day = $violations->collect('date', static fn (): AttendanceDate => new AttendanceDate($date ?? '', $today));
        $violations->throwIfAny();

        /** @var AttendanceDate $day */
        $appointments = $this->appointments->onDay($patientId, $day);
        $names = $this->professionals->names(array_map(static fn (PatientAppointment $appointment): Uuid => $appointment->professionalId, $appointments));

        $timeZone = $this->clock->timeZone();

        return array_map(static fn (PatientAppointment $appointment): array => [
            'id' => $appointment->appointmentId->value,
            'starts_at' => $appointment->startsAt->setTimezone($timeZone)->format(DateTimeInterface::ATOM),
            'ends_at' => $appointment->endsAt->setTimezone($timeZone)->format(DateTimeInterface::ATOM),
            'status' => $appointment->status,
            'professional_id' => $appointment->professionalId->value,
            'professional_name' => $names[$appointment->professionalId->value] ?? null,
        ], $appointments);
    }
}
