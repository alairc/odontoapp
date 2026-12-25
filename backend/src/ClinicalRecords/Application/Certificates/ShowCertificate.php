<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Certificates;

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
 * One certificate, with clinical.view (RN-PRO-046). The reading is audited,
 * without the content.
 *
 * @phpstan-import-type CertificateData from CertificateView
 */
#[RequiresPermission(Permissions::CLINICAL_VIEW)]
final readonly class ShowCertificate
{
    public function __construct(
        private Authorizer $authorizer,
        private CertificatesDesk $desk,
        private AuditTrail $audit,
    ) {}

    /**
     * @return CertificateData
     *
     * @throws DomainException FORBIDDEN or CERTIFICATE_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $certificateId): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_VIEW));

        $certificate = $this->desk->get($certificateId);

        $this->audit->record(new AuditEntry('clinical.certificate_viewed', 'clinical.certificate', $certificate->id(), $actor->userId, [
            'patient_id' => $certificate->patientId()->value,
        ]));

        return $this->desk->view($certificate, $actor);
    }
}
