<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\Prescription;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionRepository;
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
 * Creates a prescription draft for a patient, with clinical.documents, by any
 * user of the clinic (RN-PRO-046, D-085): the Professional (by default the
 * user, when a Professional), the items and the guidance of RN-PRO-042.
 *
 * @phpstan-import-type PrescriptionData from PrescriptionView
 */
#[RequiresPermission(Permissions::CLINICAL_DOCUMENTS)]
final readonly class DraftPrescription
{
    public function __construct(
        private Authorizer $authorizer,
        private PrescriptionsDesk $desk,
        private PrescriptionRepository $prescriptions,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return PrescriptionData
     *
     * @throws DomainException FORBIDDEN, PATIENT_NOT_FOUND or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $patientId, PrescriptionInput $input): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_DOCUMENTS));
        $this->desk->assertActivePatient($patientId);

        [$professional, $items, $guidance] = $this->desk->read($actor, $input);
        $prescription = Prescription::draft(Uuid::generate($this->clock), $this->tenant->clinicId(), $patientId, $professional, $items, $guidance, $actor->userId, $this->clock->now());

        return $this->transactions->transactional(function () use ($actor, $prescription): array {
            $this->prescriptions->save($prescription);

            $this->audit->record(new AuditEntry('clinical.prescription_drafted', 'clinical.prescription', $prescription->id(), $actor->userId, [
                'patient_id' => $prescription->patientId()->value,
                'professional_id' => $prescription->professionalId()->value,
            ]));

            return $this->desk->view($prescription, $actor);
        });
    }
}
