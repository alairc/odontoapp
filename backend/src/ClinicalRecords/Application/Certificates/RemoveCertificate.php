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
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Removes a certificate draft, logically and without a reason, with
 * clinical.documents, by any user of the clinic (RN-PRO-046). The audit keeps
 * who removed it; an issued certificate is annulled instead.
 */
#[RequiresPermission(Permissions::CLINICAL_DOCUMENTS)]
final readonly class RemoveCertificate
{
    public function __construct(
        private Authorizer $authorizer,
        private CertificatesDesk $desk,
        private CertificateRepository $certificates,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, CERTIFICATE_NOT_FOUND, VERSION_CONFLICT or CERTIFICATE_NOT_DRAFT
     */
    public function handle(Actor $actor, Uuid $certificateId, int $version): void
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_DOCUMENTS));

        $this->transactions->transactional(function () use ($actor, $certificateId, $version): void {
            $certificate = $this->desk->get($certificateId);
            $certificate->remove($version, $actor->userId, $this->clock->now());
            $this->certificates->save($certificate);

            $this->audit->record(new AuditEntry('clinical.certificate_removed', 'clinical.certificate', $certificate->id(), $actor->userId, [
                'patient_id' => $certificate->patientId()->value,
            ]));
        });
    }
}
