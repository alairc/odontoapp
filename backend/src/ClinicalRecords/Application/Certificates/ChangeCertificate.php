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
 * Changes a certificate draft freely, with clinical.documents, by any user of
 * the clinic (RN-PRO-046). An issued certificate is never changed.
 *
 * @phpstan-import-type CertificateData from CertificateView
 */
#[RequiresPermission(Permissions::CLINICAL_DOCUMENTS)]
final readonly class ChangeCertificate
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
     * @return CertificateData
     *
     * @throws DomainException FORBIDDEN, CERTIFICATE_NOT_FOUND, VERSION_CONFLICT, CERTIFICATE_NOT_DRAFT
     *                         or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $certificateId, int $version, CertificateInput $input): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_DOCUMENTS));

        return $this->transactions->transactional(function () use ($actor, $certificateId, $version, $input): array {
            $certificate = $this->desk->get($certificateId);
            $certificate->assertVersion($version);

            [$professional, $terms] = $this->desk->read($actor, $input);
            $certificate->change($version, $professional, $terms, $input->cidConsent, $actor->userId, $this->clock->now());
            $this->certificates->save($certificate);

            $this->audit->record(new AuditEntry('clinical.certificate_changed', 'clinical.certificate', $certificate->id(), $actor->userId, [
                'patient_id' => $certificate->patientId()->value,
                'professional_id' => $certificate->professionalId()->value,
            ]));

            return $this->desk->view($certificate, $actor);
        });
    }
}
