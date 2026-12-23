<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Notes;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\ClinicalNoteRepository;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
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
 * Annuls an evolution or addendum, with clinical.write, by its author or the
 * titular, with a reason, at any time (RN-PRO-005, RN-PRO-007). It is never
 * deleted: it stays visible as annulled (ADR-0010).
 *
 * @phpstan-import-type ClinicalNoteData from ClinicalNoteView
 */
#[RequiresPermission(Permissions::CLINICAL_WRITE)]
final readonly class AnnulClinicalNote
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
     * @throws DomainException FORBIDDEN, CLINICAL_NOTE_NOT_FOUND, VERSION_CONFLICT, CLINICAL_NOTE_ANNUL_NOT_ALLOWED,
     *                         CLINICAL_NOTE_ANNULLED or VALIDATION_FAILED (reason)
     */
    public function handle(Actor $actor, Uuid $noteId, int $version, ?string $reason): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_WRITE));

        return $this->transactions->transactional(function () use ($actor, $noteId, $version, $reason): array {
            $note = $this->notes->get($noteId);
            $note->assertVersion($version);

            $violations = new Violations;
            $why = $violations->collect('reason', static fn (): ChangeReason => new ChangeReason($reason ?? ''));
            $violations->throwIfAny();

            /** @var ChangeReason $why */
            $note->annul($actor->userId, $actor->titular, $why, $this->clock->now());
            $this->notes->save($note);

            $this->audit->record(new AuditEntry('clinical.note_annulled', 'clinical.clinical_note', $note->id(), $actor->userId, [
                'patient_id' => $note->patientId()->value,
            ]));

            return $this->desk->view($note, $actor);
        });
    }
}
