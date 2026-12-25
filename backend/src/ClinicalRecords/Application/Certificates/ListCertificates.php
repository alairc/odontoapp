<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Certificates;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The certificates of a patient, drafts, issued and annulled, newest
 * attendance first, with clinical.view (RN-PRO-046). The reading is audited,
 * without the content.
 *
 * @phpstan-import-type CertificateData from CertificateView
 */
#[RequiresPermission(Permissions::CLINICAL_VIEW)]
final readonly class ListCertificates
{
    public function __construct(
        private Authorizer $authorizer,
        private CertificatesDesk $desk,
        private CertificateRepository $certificates,
        private AuditTrail $audit,
    ) {}

    /**
     * @return list<CertificateData>
     *
     * @throws DomainException FORBIDDEN or PATIENT_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $patientId): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_VIEW));
        $this->desk->assertActivePatient($patientId);

        $list = $this->desk->list($this->certificates->ofPatient($patientId), $actor);

        $this->audit->record(new AuditEntry('clinical.certificates_viewed', 'patients.patient', $patientId, $actor->userId, [
            'certificates' => count($list),
        ]));

        return $list;
    }
}
