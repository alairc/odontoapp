<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Notes;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\ClinicalNoteRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The evolutions of a patient, newest first, with their addenda, versions and
 * annulments, with clinical.view (PRD-004 §1). Reading the record is audited,
 * without its content (RN-GER-009, ADR-0010).
 *
 * @phpstan-import-type ClinicalNoteData from ClinicalNoteView
 */
#[RequiresPermission(Permissions::CLINICAL_VIEW)]
final readonly class ListClinicalNotes
{
    public function __construct(
        private Authorizer $authorizer,
        private ClinicalNotesDesk $desk,
        private ClinicalNoteRepository $notes,
        private AuditTrail $audit,
    ) {}

    /**
     * @return list<ClinicalNoteData>
     *
     * @throws DomainException FORBIDDEN or PATIENT_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $patientId): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_VIEW));
        $this->desk->assertActivePatient($patientId);

        $timeline = $this->desk->timeline($this->notes->ofPatient($patientId), $actor);

        $this->audit->record(new AuditEntry('clinical.notes_viewed', 'patients.patient', $patientId, $actor->userId, [
            'evolutions' => count($timeline),
        ]));

        return $timeline;
    }
}
