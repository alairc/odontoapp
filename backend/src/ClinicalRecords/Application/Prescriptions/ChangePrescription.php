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
 * Changes a prescription draft freely, with clinical.documents, by any user of
 * the clinic (RN-PRO-046). An issued prescription is never changed.
 *
 * @phpstan-import-type PrescriptionData from PrescriptionView
 */
#[RequiresPermission(Permissions::CLINICAL_DOCUMENTS)]
final readonly class ChangePrescription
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
     * @return PrescriptionData
     *
     * @throws DomainException FORBIDDEN, PRESCRIPTION_NOT_FOUND, VERSION_CONFLICT, PRESCRIPTION_NOT_DRAFT
     *                         or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $prescriptionId, int $version, PrescriptionInput $input): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_DOCUMENTS));

        return $this->transactions->transactional(function () use ($actor, $prescriptionId, $version, $input): array {
            $prescription = $this->desk->get($prescriptionId);
            $prescription->assertVersion($version);

            [$professional, $items, $guidance] = $this->desk->read($actor, $input);
            $prescription->change($version, $professional, $items, $guidance, $actor->userId, $this->clock->now());
            $this->prescriptions->save($prescription);

            $this->audit->record(new AuditEntry('clinical.prescription_changed', 'clinical.prescription', $prescription->id(), $actor->userId, [
                'patient_id' => $prescription->patientId()->value,
                'professional_id' => $prescription->professionalId()->value,
            ]));

            return $this->desk->view($prescription, $actor);
        });
    }
}
