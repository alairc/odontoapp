<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * One version of the anamnesis with its answers, current or not (RN-PRO-012),
 * with clinical.view. Reading is audited without the answers (RN-GER-009).
 *
 * @phpstan-import-type AnamnesisData from AnamnesisView
 */
#[RequiresPermission(Permissions::CLINICAL_VIEW)]
final readonly class ShowAnamnesisVersion
{
    public function __construct(
        private Authorizer $authorizer,
        private AnamnesisDesk $desk,
        private AuditTrail $audit,
    ) {}

    /**
     * @return AnamnesisData
     *
     * @throws DomainException FORBIDDEN or ANAMNESIS_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $anamnesisId): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_VIEW));

        $anamnesis = $this->desk->get($anamnesisId);

        $this->audit->record(new AuditEntry('clinical.anamnesis_viewed', 'clinical.anamnesis', $anamnesis->id(), $actor->userId, [
            'patient_id' => $anamnesis->patientId()->value,
        ]));

        return $this->desk->view($anamnesis, $actor, $this->desk->isCurrent($anamnesis));
    }
}
