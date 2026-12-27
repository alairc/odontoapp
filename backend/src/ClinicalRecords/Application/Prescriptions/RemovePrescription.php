<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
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
 * Removes a prescription draft, logically and without a reason, with
 * clinical.documents, by any user of the clinic (RN-PRO-046). The audit keeps
 * who removed it; an issued prescription is annulled instead.
 */
#[RequiresPermission(Permissions::CLINICAL_DOCUMENTS)]
final readonly class RemovePrescription
{
    public function __construct(
        private Authorizer $authorizer,
        private PrescriptionsDesk $desk,
        private PrescriptionRepository $prescriptions,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, PRESCRIPTION_NOT_FOUND, VERSION_CONFLICT or PRESCRIPTION_NOT_DRAFT
     */
    public function handle(Actor $actor, Uuid $prescriptionId, int $version): void
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_DOCUMENTS));

        $this->transactions->transactional(function () use ($actor, $prescriptionId, $version): void {
            $prescription = $this->desk->get($prescriptionId);
            $prescription->remove($version, $actor->userId, $this->clock->now());
            $this->prescriptions->save($prescription);

            $this->audit->record(new AuditEntry('clinical.prescription_removed', 'clinical.prescription', $prescription->id(), $actor->userId, [
                'patient_id' => $prescription->patientId()->value,
            ]));
        });
    }
}
