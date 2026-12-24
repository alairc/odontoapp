<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Marks as reviewed a version the patient filled by the link (RN-PRO-014),
 * with clinical.write, by a Professional (D-081). The answers do not change.
 * Any version still not reviewed may be reviewed, current or not.
 *
 * @phpstan-import-type AnamnesisData from AnamnesisView
 */
#[RequiresPermission(Permissions::CLINICAL_WRITE)]
final readonly class ReviewAnamnesis
{
    public function __construct(
        private Authorizer $authorizer,
        private ClinicProfessionals $professionals,
        private AnamnesisDesk $desk,
        private AnamnesisRepository $anamneses,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return AnamnesisData
     *
     * @throws DomainException FORBIDDEN, ANAMNESIS_NOT_FOUND, ANAMNESIS_PROFESSIONAL_REQUIRED (403), ANAMNESIS_REVIEW_NOT_NEEDED or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $anamnesisId): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_WRITE));

        return $this->transactions->transactional(function () use ($actor, $anamnesisId): array {
            $anamnesis = $this->desk->get($anamnesisId);

            if (! $this->professionals->isActiveProfessional($actor->userId)) {
                throw DomainException::notAllowed('ANAMNESIS_PROFESSIONAL_REQUIRED', 'Só profissionais revisam a anamnese enviada pelo paciente.');
            }

            $anamnesis->review($actor->userId, $this->clock->now());
            $this->anamneses->save($anamnesis);

            $this->audit->record(new AuditEntry('clinical.anamnesis_reviewed', 'clinical.anamnesis', $anamnesis->id(), $actor->userId, [
                'patient_id' => $anamnesis->patientId()->value,
            ]));

            return $this->desk->view($anamnesis, $actor, $this->desk->isCurrent($anamnesis));
        });
    }
}
