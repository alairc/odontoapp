<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application\UpdatePatient;

use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Patients\Application\PatientRules;
use OdontoApp\Patients\Contracts\Events\V1\PatientUpdated as PatientUpdatedV1;
use OdontoApp\Patients\Contracts\Permissions;
use OdontoApp\Patients\Domain\PatientRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Edits the record of a patient with patients.manage (PRD-002 §2.1), under the
 * same rules as the registration: the patient's own CPF is no conflict
 * (RN-PAC-003). A patient of another clinic is "not found" (ADR-0004).
 */
#[RequiresPermission(Permissions::PATIENTS_MANAGE)]
final readonly class UpdatePatient
{
    public function __construct(
        private Authorizer $authorizer,
        private PatientRules $rules,
        private PatientRepository $patients,
        private TransactionManager $transactions,
        private EventPublisher $events,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, PATIENT_NOT_FOUND, VERSION_CONFLICT, PATIENT_REMOVED, or VALIDATION_FAILED with every broken field
     */
    public function handle(UpdatePatientCommand $command): void
    {
        $this->authorizer->check($command->actor, new Permission(Permissions::PATIENTS_MANAGE));

        $this->transactions->transactional(function () use ($command): void {
            $patient = $this->patients->get($command->patientId);
            $patient->assertVersion($command->version);
            $patient->assertNotRemoved();

            $data = $this->rules->validate($command->data, $patient->id(), $patient->data()->priceTableId);
            $now = $this->clock->now();

            $patient->update($data, Uuid::generate($this->clock), $now);
            $this->patients->save($patient);
            $patient->releaseEvents();

            $this->events->publish(new PatientUpdatedV1(
                Uuid::generate($this->clock),
                $now,
                $patient->id(),
                $patient->clinicId(),
                $data->name->value,
                $data->mobile?->value,
                $data->cpf?->masked(),
                $data->birthDate?->value,
            ));

            $this->audit->record(new AuditEntry('patients.patient_updated', 'patients.patient', $patient->id(), $command->actor->userId, []));
        });
    }
}
