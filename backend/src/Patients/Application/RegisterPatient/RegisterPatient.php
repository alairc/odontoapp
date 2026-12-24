<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application\RegisterPatient;

use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Patients\Application\PatientRules;
use OdontoApp\Patients\Contracts\Events\V1\PatientRegistered as PatientRegisteredV1;
use OdontoApp\Patients\Contracts\Permissions;
use OdontoApp\Patients\Domain\Patient;
use OdontoApp\Patients\Domain\PatientRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Registers a patient of the clinic with patients.manage (PRD-002 §2.1). Only
 * the name is required (RN-PAC-002); the CPF is unique in the clinic (RN-PAC-003)
 * and the reference dentist is a professional of the clinic (RN-PAC-009).
 */
#[RequiresPermission(Permissions::PATIENTS_MANAGE)]
final readonly class RegisterPatient
{
    public function __construct(
        private Authorizer $authorizer,
        private PatientRules $rules,
        private PatientRepository $patients,
        private TransactionManager $transactions,
        private EventPublisher $events,
        private AuditTrail $audit,
        private TenantContext $tenant,
        private Clock $clock,
    ) {}

    /**
     * @return Uuid the new patient_id
     *
     * @throws DomainException FORBIDDEN, or VALIDATION_FAILED with every broken field
     */
    public function handle(RegisterPatientCommand $command): Uuid
    {
        $this->authorizer->check($command->actor, new Permission(Permissions::PATIENTS_MANAGE));

        $data = $this->rules->validate($command->data);
        $id = Uuid::generate($this->clock);

        return $this->transactions->transactional(function () use ($command, $data, $id): Uuid {
            $now = $this->clock->now();
            $patient = Patient::register($id, $this->tenant->clinicId(), $data, Uuid::generate($this->clock), $now);

            $this->patients->add($patient);
            $patient->releaseEvents();

            $this->events->publish(new PatientRegisteredV1(
                Uuid::generate($this->clock),
                $now,
                $id,
                $patient->clinicId(),
                $data->name->value,
                $data->mobile?->value,
                $data->cpf?->masked(),
                $data->birthDate?->value,
            ));

            $this->audit->record(new AuditEntry('patients.patient_registered', 'patients.patient', $id, $command->actor->userId, []));

            return $id;
        });
    }
}
