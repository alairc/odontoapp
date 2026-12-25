<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionRepository;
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
 * Annuls an issued prescription with a reason, with clinical.documents, by its
 * Professional or the titular (RN-PRO-046, D-085). It stays in the record as
 * annulled and no longer prints.
 *
 * @phpstan-import-type PrescriptionData from PrescriptionView
 */
#[RequiresPermission(Permissions::CLINICAL_DOCUMENTS)]
final readonly class AnnulPrescription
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
     * @throws DomainException FORBIDDEN, PRESCRIPTION_NOT_FOUND, VERSION_CONFLICT, PRESCRIPTION_ANNUL_NOT_ALLOWED,
     *                         PRESCRIPTION_NOT_ISSUED, PRESCRIPTION_ANNULLED or VALIDATION_FAILED (reason)
     */
    public function handle(Actor $actor, Uuid $prescriptionId, int $version, ?string $reason): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_DOCUMENTS));

        return $this->transactions->transactional(function () use ($actor, $prescriptionId, $version, $reason): array {
            $prescription = $this->desk->get($prescriptionId);

            $violations = new Violations;
            $why = $violations->collect('reason', static fn (): ChangeReason => new ChangeReason($reason ?? ''));
            $violations->throwIfAny();

            /** @var ChangeReason $why */
            $prescription->annul($version, $actor->userId, $actor->titular, $why, $this->clock->now());
            $this->prescriptions->save($prescription);

            $this->audit->record(new AuditEntry('clinical.prescription_annulled', 'clinical.prescription', $prescription->id(), $actor->userId, [
                'patient_id' => $prescription->patientId()->value,
            ]));

            return $this->desk->view($prescription, $actor);
        });
    }
}
