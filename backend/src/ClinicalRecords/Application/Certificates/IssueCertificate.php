<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Certificates;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Certificates\Certificate;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateRepository;
use OdontoApp\ClinicalRecords\Domain\Certificates\IssuedData;
use OdontoApp\Clinics\Contracts\Documents\ClinicDocumentHeaders;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Issues a certificate draft, with clinical.documents, only by its
 * Professional and only with a CRO/UF (RN-PRO-046, CA-PRO-005). The
 * certificate keeps what it prints (RN-PRO-049): the patient's name, the
 * Professional with the CRO/UF, the clinic's trade name, commercial address
 * and phone, and the day it was issued.
 *
 * @phpstan-import-type CertificateData from CertificateView
 */
#[RequiresPermission(Permissions::CLINICAL_DOCUMENTS)]
final readonly class IssueCertificate
{
    public function __construct(
        private Authorizer $authorizer,
        private CertificatesDesk $desk,
        private CertificateRepository $certificates,
        private ClinicProfessionals $professionals,
        private ClinicPatients $patients,
        private ClinicDocumentHeaders $headers,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return CertificateData
     *
     * @throws DomainException FORBIDDEN, CERTIFICATE_NOT_FOUND, VERSION_CONFLICT, CERTIFICATE_ISSUE_NOT_ALLOWED,
     *                         CERTIFICATE_NOT_DRAFT or PROFESSIONAL_LICENSE_REQUIRED
     */
    public function handle(Actor $actor, Uuid $certificateId, int $version): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_DOCUMENTS));

        return $this->transactions->transactional(function () use ($actor, $certificateId, $version): array {
            $certificate = $this->desk->get($certificateId);
            $certificate->assertVersion($version);

            if (! $actor->userId->equals($certificate->professionalId())) {
                throw Certificate::issueNotAllowed();
            }

            $certificate->issue($version, $actor->userId, $this->issuedData($certificate), $this->clock->now());
            $this->certificates->save($certificate);

            $this->audit->record(new AuditEntry('clinical.certificate_issued', 'clinical.certificate', $certificate->id(), $actor->userId, [
                'patient_id' => $certificate->patientId()->value,
            ]));

            return $this->desk->view($certificate, $actor);
        });
    }

    /**
     * @throws DomainException PROFESSIONAL_LICENSE_REQUIRED or CERTIFICATE_NOT_FOUND
     */
    private function issuedData(Certificate $certificate): IssuedData
    {
        $license = $this->professionals->licenseOf($certificate->professionalId()) ?? throw IssuedData::licenseRequired();
        $patientName = $this->patients->activeNames([$certificate->patientId()])[$certificate->patientId()->value]
            ?? throw DomainException::notFound('CERTIFICATE_NOT_FOUND', 'Atestado não encontrado.');
        $header = $this->headers->header($this->tenant->clinicId());

        return new IssuedData(
            $patientName,
            $license->name,
            $license->croNumber,
            $license->croState,
            $header->tradeName,
            $header->address->line(),
            $header->address->city,
            $header->address->state,
            $header->commercialPhone,
            $this->clock->today()->format('Y-m-d'),
        );
    }
}
