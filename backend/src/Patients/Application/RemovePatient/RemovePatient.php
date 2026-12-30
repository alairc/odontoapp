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
use OdontoApp\Receivables\Contracts\PlanAccounts;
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
 * A patient with active appointments ahead (T-157) or with open installments
 * (D-087) is not removed, and the answer lists both (RN-PAC-031), read through
 * the contracts of Scheduling and Receivables.
 */
#[RequiresPermission(Permissions::PATIENTS_DELETE)]
final readonly class RemovePatient
{
    private const string APPOINTMENTS_MESSAGE = 'O paciente tem agendamentos futuros. Cancele ou remarque antes de excluir.';

    public function __construct(
        private Authorizer $authorizer,
        private PatientRepository $patients,
        private PatientAppointments $appointments,
        private PlanAccounts $accounts,
        private TransactionManager $transactions,
        private EventPublisher $events,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, PATIENT_NOT_FOUND, PATIENT_REMOVED, PATIENT_HAS_UPCOMING_APPOINTMENTS, PATIENT_HAS_OPEN_INSTALLMENTS or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $patientId): void
    {
        $this->authorizer->check($actor, new Permission(Permissions::PATIENTS_DELETE));

        $this->transactions->transactional(function () use ($actor, $patientId): void {
            $patient = $this->patients->get($patientId);
            $now = $this->clock->now();
            $this->assertNothingPending($patientId, $now);

            $patient->remove($actor->userId, Uuid::generate($this->clock), $now);
            $this->patients->save($patient);
            $patient->releaseEvents();

            $this->events->publish(new PatientRemovedV1(Uuid::generate($this->clock), $now, $patient->id(), $patient->clinicId()));
            $this->audit->record(new AuditEntry('patients.patient_removed', 'patients.patient', $patient->id(), $actor->userId, []));
        });
    }

    /**
     * Everything that stops the removal at once; the code is the first block's.
     *
     * @throws DomainException PATIENT_HAS_UPCOMING_APPOINTMENTS or PATIENT_HAS_OPEN_INSTALLMENTS
     */
    private function assertNothingPending(Uuid $patientId, DateTimeImmutable $now): void
    {
        $appointments = $this->upcomingAppointments($patientId, $now);
        $reasons = [...$appointments, ...$this->openInstallments($patientId)];

        if ($reasons === []) {
            return;
        }

        $message = $appointments === [] ? 'O paciente tem parcelas em aberto. Receba as parcelas ou cancele o plano antes de excluir.' : self::APPOINTMENTS_MESSAGE;

        throw new DomainException(ErrorKind::BusinessRule, $reasons[0]->code, $message, [], null, $reasons);
    }

    /**
     * One reason per appointment, with its day and times on the clinic's clock.
     *
     * @return list<Reason>
     */
    private function upcomingAppointments(Uuid $patientId, DateTimeImmutable $now): array
    {
        $timeZone = $this->clock->timeZone();

        return array_map(static fn (UpcomingAppointment $appointment): Reason => new Reason('PATIENT_HAS_UPCOMING_APPOINTMENTS', self::APPOINTMENTS_MESSAGE, [
            'appointment_id' => $appointment->appointmentId->value,
            'professional_id' => $appointment->professionalId->value,
            'date' => $appointment->startsAt->setTimezone($timeZone)->format('Y-m-d'),
            'start' => $appointment->startsAt->setTimezone($timeZone)->format('H:i'),
            'end' => $appointment->endsAt->setTimezone($timeZone)->format('H:i'),
        ]), $this->appointments->upcoming($patientId, $now));
    }

    /**
     * One reason per plan, without values: who removes may not see them (RN-PLA-005).
     *
     * @return list<Reason>
     */
    private function openInstallments(Uuid $patientId): array
    {
        return array_map(static fn (array $plan): Reason => new Reason(
            'PATIENT_HAS_OPEN_INSTALLMENTS',
            "O plano {$plan['number']} tem ".($plan['open_installments'] === 1 ? '1 parcela' : "{$plan['open_installments']} parcelas").' em aberto.',
            ['plan_id' => $plan['plan_id'], 'plan_number' => $plan['number']],
        ), $this->accounts->withOpenInstallments($patientId));
    }
}
