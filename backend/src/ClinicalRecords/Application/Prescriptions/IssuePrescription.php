<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

use OdontoApp\ClinicalRecords\Application\Documents\IssuedDataReader;
use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\Prescription;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionRepository;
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
 * Issues a prescription draft, with clinical.documents, only by its
 * Professional and only with a CRO/UF (RN-PRO-046, CA-PRO-005). The
 * prescription keeps what it prints (RN-PRO-049): the patient's name, the
 * Professional with the CRO/UF, the clinic's trade name, commercial address
 * and phone, and the day it was issued.
 *
 * @phpstan-import-type PrescriptionData from PrescriptionView
 */
#[RequiresPermission(Permissions::CLINICAL_DOCUMENTS)]
final readonly class IssuePrescription
{
    public function __construct(
        private Authorizer $authorizer,
        private PrescriptionsDesk $desk,
        private PrescriptionRepository $prescriptions,
        private IssuedDataReader $issued,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return PrescriptionData
     *
     * @throws DomainException FORBIDDEN, PRESCRIPTION_NOT_FOUND, VERSION_CONFLICT, PRESCRIPTION_ISSUE_NOT_ALLOWED,
     *                         PRESCRIPTION_NOT_DRAFT or PROFESSIONAL_LICENSE_REQUIRED
     */
    public function handle(Actor $actor, Uuid $prescriptionId, int $version): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_DOCUMENTS));

        return $this->transactions->transactional(function () use ($actor, $prescriptionId, $version): array {
            $prescription = $this->desk->get($prescriptionId);
            $prescription->assertVersion($version);

            if (! $actor->userId->equals($prescription->professionalId())) {
                throw Prescription::issueNotAllowed();
            }

            $prescription->issue($version, $actor->userId, $this->issued->read($prescription->professionalId(), $prescription->patientId(), DomainException::notFound('PRESCRIPTION_NOT_FOUND', 'Receita não encontrada.')), $this->clock->now());
            $this->prescriptions->save($prescription);

            $this->audit->record(new AuditEntry('clinical.prescription_issued', 'clinical.prescription', $prescription->id(), $actor->userId, [
                'patient_id' => $prescription->patientId()->value,
            ]));

            return $this->desk->view($prescription, $actor);
        });
    }
}
