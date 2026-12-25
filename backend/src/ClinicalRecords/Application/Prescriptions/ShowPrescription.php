<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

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
 * One prescription, with clinical.view (RN-PRO-046). The reading is audited,
 * without the content.
 *
 * @phpstan-import-type PrescriptionData from PrescriptionView
 */
#[RequiresPermission(Permissions::CLINICAL_VIEW)]
final readonly class ShowPrescription
{
    public function __construct(
        private Authorizer $authorizer,
        private PrescriptionsDesk $desk,
        private AuditTrail $audit,
    ) {}

    /**
     * @return PrescriptionData
     *
     * @throws DomainException FORBIDDEN or PRESCRIPTION_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $prescriptionId): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_VIEW));

        $prescription = $this->desk->get($prescriptionId);

        $this->audit->record(new AuditEntry('clinical.prescription_viewed', 'clinical.prescription', $prescription->id(), $actor->userId, [
            'patient_id' => $prescription->patientId()->value,
        ]));

        return $this->desk->view($prescription, $actor);
    }
}
