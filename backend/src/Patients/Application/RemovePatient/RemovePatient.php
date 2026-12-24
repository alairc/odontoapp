<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application\RemovePatient;

use DateTimeImmutable;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Patients\Contracts\Events\V1\PatientRemoved as PatientRemovedV1;
use OdontoApp\Patients\Contracts\Permissions;
use OdontoApp\Patients\Domain\PatientRepository;
use OdontoApp\Scheduling\Contracts\PatientAppointments;
use OdontoApp\Scheduling\Contracts\UpcomingAppointment;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Error\Reason;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Removes a patient, logically, with patients.delete (RN-PAC-030): the patient
 * leaves the lists and the searches and frees the CPF (T-149); the record
 * stays readable (T-150).
 *
 * A patient with active appointments ahead is not removed, and the answer
 * lists them (RN-PAC-031, T-157), read through the Scheduling contract. The
 * other block of RN-PAC-031, open instalments, comes with Receivables.
 */
#[RequiresPermission(Permissions::PATIENTS_DELETE)]
final readonly class RemovePatient
{
    public function __construct(
        private Authorizer $authorizer,
        private PatientRepository $patients,
        private PatientAppointments $appointments,
        private TransactionManager $transactions,
        private EventPublisher $events,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, PATIENT_NOT_FOUND, PATIENT_REMOVED, PATIENT_HAS_UPCOMING_APPOINTMENTS or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $patientId): void
    {
        $this->authorizer->check($actor, new Permission(Permissions::PATIENTS_DELETE));

        $this->transactions->transactional(function () use ($actor, $patientId): void {
            $patient = $this->patients->get($patientId);
            $now = $this->clock->now();
            $this->assertNoUpcomingAppointments($patientId, $now);

            $patient->remove($actor->userId, Uuid::generate($this->clock), $now);
            $this->patients->save($patient);
            $patient->releaseEvents();

            $this->events->publish(new PatientRemovedV1(Uuid::generate($this->clock), $now, $patient->id(), $patient->clinicId()));
            $this->audit->record(new AuditEntry('patients.patient_removed', 'patients.patient', $patient->id(), $actor->userId, []));
        });
    }

    /**
     * @throws DomainException PATIENT_HAS_UPCOMING_APPOINTMENTS, one reason per appointment, with its day and times on the clinic's clock
     */
    private function assertNoUpcomingAppointments(Uuid $patientId, DateTimeImmutable $now): void
    {
        $timeZone = $this->clock->timeZone();
        $message = 'O paciente tem agendamentos futuros. Cancele ou remarque antes de excluir.';
        $reasons = array_map(static fn (UpcomingAppointment $appointment): Reason => new Reason('PATIENT_HAS_UPCOMING_APPOINTMENTS', $message, [
            'appointment_id' => $appointment->appointmentId->value,
            'professional_id' => $appointment->professionalId->value,
            'date' => $appointment->startsAt->setTimezone($timeZone)->format('Y-m-d'),
            'start' => $appointment->startsAt->setTimezone($timeZone)->format('H:i'),
            'end' => $appointment->endsAt->setTimezone($timeZone)->format('H:i'),
        ]), $this->appointments->upcoming($patientId, $now));

        if ($reasons !== []) {
            throw new DomainException(ErrorKind::BusinessRule, 'PATIENT_HAS_UPCOMING_APPOINTMENTS', $message, [], null, $reasons);
        }
    }
}
