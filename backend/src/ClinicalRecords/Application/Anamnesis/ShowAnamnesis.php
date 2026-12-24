<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The anamnesis of a patient, with clinical.view: the current version with its
 * answers, or null when there is none ("sem anamnese", RN-PRO-013), and every
 * version, newest first (RN-PRO-012). Reading is audited without the answers
 * (RN-GER-009, ADR-0010).
 *
 * @phpstan-import-type AnamnesisData from AnamnesisView
 */
#[RequiresPermission(Permissions::CLINICAL_VIEW)]
final readonly class ShowAnamnesis
{
    public function __construct(
        private Authorizer $authorizer,
        private AnamnesisDesk $desk,
        private AnamnesisRepository $anamneses,
        private AuditTrail $audit,
    ) {}

    /**
     * @return array{current: AnamnesisData|null, versions: list<AnamnesisData>}
     *
     * @throws DomainException FORBIDDEN or PATIENT_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $patientId): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_VIEW));
        $this->desk->assertActivePatient($patientId);

        $versions = $this->anamneses->ofPatient($patientId);

        $this->audit->record(new AuditEntry('clinical.anamnesis_viewed', 'patients.patient', $patientId, $actor->userId, [
            'versions' => count($versions),
        ]));

        return [
            'current' => $versions === [] ? null : $this->desk->view($versions[0], $actor, true),
            'versions' => $this->desk->history($versions, $actor),
        ];
    }
}
