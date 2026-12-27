<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Certificates;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Certificates\Certificate;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Creates a certificate draft for a patient, with clinical.documents, by any
 * user of the clinic (RN-PRO-046, D-085): the Professional (by default the
 * user, when a Professional) and the terms of RN-PRO-043.
 *
 * @phpstan-import-type CertificateData from CertificateView
 */
#[RequiresPermission(Permissions::CLINICAL_DOCUMENTS)]
final readonly class DraftCertificate
{
    public function __construct(
        private Authorizer $authorizer,
        private CertificatesDesk $desk,
        private CertificateRepository $certificates,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return CertificateData
     *
     * @throws DomainException FORBIDDEN, PATIENT_NOT_FOUND or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $patientId, CertificateInput $input): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_DOCUMENTS));
        $this->desk->assertActivePatient($patientId);

        [$professional, $terms] = $this->desk->read($actor, $input);
        $certificate = Certificate::draft(Uuid::generate($this->clock), $this->tenant->clinicId(), $patientId, $professional, $terms, $input->cidConsent, $actor->userId, $this->clock->now());

        return $this->transactions->transactional(function () use ($actor, $certificate): array {
            $this->certificates->save($certificate);

            $this->audit->record(new AuditEntry('clinical.certificate_drafted', 'clinical.certificate', $certificate->id(), $actor->userId, [
                'patient_id' => $certificate->patientId()->value,
                'professional_id' => $certificate->professionalId()->value,
            ]));

            return $this->desk->view($certificate, $actor);
        });
    }
}
