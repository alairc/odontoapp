<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application\RemovePatient;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Patients\Contracts\Events\V1\PatientRemoved as PatientRemovedV1;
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
 * Removes a patient, logically, with patients.delete (RN-PAC-030): the patient
 * leaves the lists and the searches and frees the CPF (T-149); the record
 * stays readable (T-150).
 *
 * The blocks of RN-PAC-031 (open instalments, future appointments) come with
 * the Agenda and Finance modules, which do not exist yet.
 */
#[RequiresPermission(Permissions::PATIENTS_DELETE)]
final readonly class RemovePatient
{
    public function __construct(
        private Authorizer $authorizer,
        private PatientRepository $patients,
        private TransactionManager $transactions,
        private EventPublisher $events,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, PATIENT_NOT_FOUND, PATIENT_REMOVED or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $patientId): void
    {
        $this->authorizer->check($actor, new Permission(Permissions::PATIENTS_DELETE));

        $this->transactions->transactional(function () use ($actor, $patientId): void {
            $patient = $this->patients->get($patientId);
            $now = $this->clock->now();

            $patient->remove($actor->userId, Uuid::generate($this->clock), $now);
            $this->patients->save($patient);
            $patient->releaseEvents();

            $this->events->publish(new PatientRemovedV1(Uuid::generate($this->clock), $now, $patient->id(), $patient->clinicId()));
            $this->audit->record(new AuditEntry('patients.patient_removed', 'patients.patient', $patient->id(), $actor->userId, []));
        });
    }
}
