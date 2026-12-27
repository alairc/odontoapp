<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Notes;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\ClinicalNoteRepository;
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
 * Adds an addendum under an evolution, with clinical.write, at any time and by
 * any user, author or not (RN-PRO-007, D-073): its own text, date and author.
 *
 * @phpstan-import-type ClinicalNoteData from ClinicalNoteView
 */
#[RequiresPermission(Permissions::CLINICAL_WRITE)]
final readonly class AddClinicalNoteAddendum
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
     * @throws DomainException FORBIDDEN, CLINICAL_NOTE_NOT_FOUND, CLINICAL_NOTE_IS_ADDENDUM, CLINICAL_NOTE_ANNULLED or VALIDATION_FAILED
     */
    public function handle(Actor $actor, Uuid $noteId, ?string $text): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_WRITE));

        return $this->transactions->transactional(function () use ($actor, $noteId, $text): array {
            $evolution = $this->notes->get($noteId);

            $violations = new Violations;
            $body = $violations->collect('text', static fn (): ClinicalText => new ClinicalText($text ?? ''));
            $violations->throwIfAny();

            /** @var ClinicalText $body */
            $addendum = $evolution->addendum(Uuid::generate($this->clock), $actor->userId, $body, $this->clock->now());
            $this->notes->save($addendum);

            $this->audit->record(new AuditEntry('clinical.addendum_added', 'clinical.clinical_note', $addendum->id(), $actor->userId, [
                'patient_id' => $addendum->patientId()->value,
                'addendum_of' => $evolution->id()->value,
            ]));

            return $this->desk->view($addendum, $actor);
        });
    }
}
