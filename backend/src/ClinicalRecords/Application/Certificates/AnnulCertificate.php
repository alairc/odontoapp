<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Certificates;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateRepository;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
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
 * Annuls an issued certificate with a reason, with clinical.documents, by its
 * Professional or the titular (RN-PRO-046, D-085). It stays in the record as
 * annulled and no longer prints.
 *
 * @phpstan-import-type CertificateData from CertificateView
 */
#[RequiresPermission(Permissions::CLINICAL_DOCUMENTS)]
final readonly class AnnulCertificate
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
     * @throws DomainException FORBIDDEN, CERTIFICATE_NOT_FOUND, VERSION_CONFLICT, CERTIFICATE_ANNUL_NOT_ALLOWED,
     *                         CERTIFICATE_NOT_ISSUED, CERTIFICATE_ANNULLED or VALIDATION_FAILED (reason)
     */
    public function handle(Actor $actor, Uuid $certificateId, int $version, ?string $reason): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_DOCUMENTS));

        return $this->transactions->transactional(function () use ($actor, $certificateId, $version, $reason): array {
            $certificate = $this->desk->get($certificateId);

            $violations = new Violations;
            $why = $violations->collect('reason', static fn (): ChangeReason => new ChangeReason($reason ?? ''));
            $violations->throwIfAny();

            /** @var ChangeReason $why */
            $certificate->annul($version, $actor->userId, $actor->titular, $why, $this->clock->now());
            $this->certificates->save($certificate);

            $this->audit->record(new AuditEntry('clinical.certificate_annulled', 'clinical.certificate', $certificate->id(), $actor->userId, [
                'patient_id' => $certificate->patientId()->value,
            ]));

            return $this->desk->view($certificate, $actor);
        });
    }
}
