<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Notes;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\ClinicalNoteRepository;
use OdontoApp\ClinicalRecords\Domain\ValueObject\AttendanceDate;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ClinicalText;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Corrects an evolution or addendum, with clinical.write, only by its author
 * and only within 24 hours of recording (RN-PRO-004); what it replaces stays as
 * a version, with the reason. For an addendum only the text changes.
 *
 * @phpstan-import-type ClinicalNoteData from ClinicalNoteView
 */
#[RequiresPermission(Permissions::CLINICAL_WRITE)]
final readonly class CorrectClinicalNote
{
    public function __construct(
        private Authorizer $authorizer,
        private ClinicalNotesDesk $desk,
        private ClinicalNoteRepository $notes,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return ClinicalNoteData
     *
     * @throws DomainException FORBIDDEN, CLINICAL_NOTE_NOT_FOUND, VERSION_CONFLICT, CLINICAL_NOTE_EDIT_NOT_ALLOWED,
     *                         CLINICAL_NOTE_ANNULLED, CLINICAL_NOTE_LOCKED or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $noteId, int $version, ?string $date, ?string $text, ?string $reason): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_WRITE));

        return $this->transactions->transactional(function () use ($actor, $noteId, $version, $date, $text, $reason): array {
            $note = $this->notes->get($noteId);
            $note->assertVersion($version);

            $violations = new Violations;
            $today = $this->desk->today();
            $attendedOn = $note->addendumOf() === null
                ? $violations->collect('date', static fn (): AttendanceDate => new AttendanceDate($date ?? '', $today))
                : null;
            $body = $violations->collect('text', static fn (): ClinicalText => new ClinicalText($text ?? ''));
            $why = $violations->collect('reason', static fn (): ChangeReason => new ChangeReason($reason ?? ''));
            $violations->throwIfAny();

            /** @var ClinicalText $body */
            /** @var ChangeReason $why */
            $note->correct($actor->userId, $body, $attendedOn, $why, $this->clock->now());
            $this->notes->save($note);

            $this->audit->record(new AuditEntry('clinical.note_corrected', 'clinical.clinical_note', $note->id(), $actor->userId, [
                'patient_id' => $note->patientId()->value,
                'versions' => count($note->versions()),
            ]));

            return $this->desk->view($note, $actor);
        });
    }
}
