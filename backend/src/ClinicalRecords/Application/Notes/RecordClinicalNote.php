<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Notes;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\ClinicalNote;
use OdontoApp\ClinicalRecords\Domain\ClinicalNoteRepository;
use OdontoApp\ClinicalRecords\Domain\ValueObject\AppointmentLink;
use OdontoApp\ClinicalRecords\Domain\ValueObject\AttendanceDate;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ClinicalText;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Records an evolution of a patient, with clinical.write, by a Professional of
 * the clinic, who is its author (RN-PRO-001, D-073): day of the visit (not in
 * the future) and text up to 5,000 characters (RN-PRO-002). It may be linked
 * to an active appointment of the patient on that day (RN-PRO-006).
 *
 * @phpstan-import-type ClinicalNoteData from ClinicalNoteView
 */
#[RequiresPermission(Permissions::CLINICAL_WRITE)]
final readonly class RecordClinicalNote
{
    public function __construct(
        private Authorizer $authorizer,
        private ClinicProfessionals $professionals,
        private ClinicalNotesDesk $desk,
        private NoteAppointments $appointments,
        private ClinicalNoteRepository $notes,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return ClinicalNoteData
     *
     * @throws DomainException FORBIDDEN, PATIENT_NOT_FOUND, CLINICAL_NOTE_PROFESSIONAL_REQUIRED or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $patientId, ?string $date, ?string $text, ?string $appointmentId = null): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_WRITE));

        $this->desk->assertActivePatient($patientId);

        if (! $this->professionals->isActiveProfessional($actor->userId)) {
            throw DomainException::notAllowed('CLINICAL_NOTE_PROFESSIONAL_REQUIRED', 'Só profissionais registram evoluções. Registre um adendo numa evolução.');
        }

        $violations = new Violations;
        $today = $this->desk->today();
        $attendedOn = $violations->collect('date', static fn (): AttendanceDate => new AttendanceDate($date ?? '', $today));
        $body = $violations->collect('text', static fn (): ClinicalText => new ClinicalText($text ?? ''));
        $appointment = $attendedOn instanceof AttendanceDate && $appointmentId !== null && $appointmentId !== ''
            ? $violations->collect('appointment_id', fn (): AppointmentLink => $this->appointments->link($patientId, $attendedOn, $appointmentId))
            : null;
        $violations->throwIfAny();

        /** @var AttendanceDate $attendedOn */
        /** @var ClinicalText $body */
        /** @var AppointmentLink|null $appointment */
        $note = ClinicalNote::record(Uuid::generate($this->clock), $this->tenant->clinicId(), $patientId, $actor->userId, $attendedOn, $body, $this->clock->now(), $appointment);

        return $this->transactions->transactional(function () use ($actor, $note): array {
            $this->notes->save($note);

            $this->audit->record(new AuditEntry('clinical.note_recorded', 'clinical.clinical_note', $note->id(), $actor->userId, [
                'patient_id' => $note->patientId()->value,
                'appointment_id' => $note->appointment()?->appointmentId->value,
            ]));

            return $this->desk->view($note, $actor);
        });
    }
}
