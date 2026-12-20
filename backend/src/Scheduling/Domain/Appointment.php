<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OdontoApp\Scheduling\Domain\Event\AppointmentRescheduled;
use OdontoApp\Scheduling\Domain\Event\AppointmentStatusChanged;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Error\Reason;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * One entry on a professional's agenda (RN-AGE-001): a treatment for an active
 * patient (RN-AGE-011) or a commitment with a description (RN-AGE-012), on one
 * day (RN-AGE-005), with an optional note (RN-AGE-015).
 *
 * The aggregate keeps the instants of its start and end, read on the clinic's
 * clock when it was scheduled: the database refuses two active appointments
 * that overlap on the same agenda (RN-AGE-010, T-156). Whether a time is free
 * is checked by the use case against the grid and the other appointments.
 */
final class Appointment extends AggregateRoot
{
    public const int TEXT_MAX_LENGTH = 300;

    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $professionalId,
        private readonly AppointmentKind $kind,
        private readonly ?Uuid $patientId,
        private readonly ?FreeText $description,
        private ?FreeText $note,
        private AppointmentTime $time,
        private DateTimeImmutable $startsAt,
        private DateTimeImmutable $endsAt,
        private AppointmentStatus $status,
        private ?DateTimeImmutable $reminderDoneAt,
        private ?Uuid $reminderDoneBy,
        private readonly Uuid $createdBy,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
        if (($kind === AppointmentKind::Treatment) !== ($patientId !== null)) {
            throw new InvalidArgumentException('A treatment has a patient; a commitment has none.');
        }

        if (($kind === AppointmentKind::Commitment) !== ($description !== null)) {
            throw new InvalidArgumentException('A commitment has a description; a treatment has none.');
        }

        if (($reminderDoneAt === null) !== ($reminderDoneBy === null)) {
            throw new InvalidArgumentException('A reminder mark has both who and when.');
        }
    }

    /** A treatment for a patient the caller found active in the clinic (RN-AGE-011), scheduled. */
    public static function scheduleTreatment(
        Uuid $id,
        Uuid $clinicId,
        Uuid $professionalId,
        Uuid $patientId,
        AppointmentTime $time,
        ?FreeText $note,
        DateTimeZone $timeZone,
        Uuid $createdBy,
        DateTimeImmutable $createdAt,
    ): self {
        return new self(
            $id, $clinicId, $professionalId, AppointmentKind::Treatment, $patientId, null, $note,
            $time, $time->startsAt($timeZone), $time->endsAt($timeZone), AppointmentStatus::Scheduled,
            null, null, $createdBy, $createdAt, $createdAt,
        );
    }

    /** A commitment of the professional, without patient (RN-AGE-012), scheduled. */
    public static function scheduleCommitment(
        Uuid $id,
        Uuid $clinicId,
        Uuid $professionalId,
        FreeText $description,
        AppointmentTime $time,
        ?FreeText $note,
        DateTimeZone $timeZone,
        Uuid $createdBy,
        DateTimeImmutable $createdAt,
    ): self {
        return new self(
            $id, $clinicId, $professionalId, AppointmentKind::Commitment, null, $description, $note,
            $time, $time->startsAt($timeZone), $time->endsAt($timeZone), AppointmentStatus::Scheduled,
            null, null, $createdBy, $createdAt, $createdAt,
        );
    }

    /** Rebuilds a stored appointment (repository only); the day and times are read on the clinic's clock. */
    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $professionalId,
        AppointmentKind $kind,
        ?Uuid $patientId,
        ?FreeText $description,
        ?FreeText $note,
        DateTimeImmutable $startsAt,
        DateTimeImmutable $endsAt,
        AppointmentStatus $status,
        ?DateTimeImmutable $reminderDoneAt,
        ?Uuid $reminderDoneBy,
        Uuid $createdBy,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
        int $version,
        DateTimeZone $timeZone,
    ): self {
        $appointment = new self(
            $id, $clinicId, $professionalId, $kind, $patientId, $description, $note,
            AppointmentTime::between($startsAt, $endsAt, $timeZone), $startsAt, $endsAt, $status,
            $reminderDoneAt, $reminderDoneBy, $createdBy, $createdAt, $updatedAt,
        );
        $appointment->restoreVersion($version);

        return $appointment;
    }

    /**
     * Moves the appointment to another time on the same agenda (RN-AGE-013).
     * Whether the new time is free is the caller's check.
     *
     * @throws DomainException APPOINTMENT_NOT_RESCHEDULABLE when it is cancelled or missed
     */
    public function reschedule(AppointmentTime $time, DateTimeZone $timeZone, Uuid $eventId, DateTimeImmutable $at): void
    {
        if (! $this->status->isActive()) {
            throw DomainException::businessRule('APPOINTMENT_NOT_RESCHEDULABLE', 'Agendamento cancelado ou com falta não pode ser remarcado.');
        }

        $from = $this->time;
        $this->time = $time;
        $this->startsAt = $time->startsAt($timeZone);
        $this->endsAt = $time->endsAt($timeZone);
        $this->updatedAt = $at;

        $this->recordThat(new AppointmentRescheduled($eventId, $this->id, $at, $from, $time));
    }

    /**
     * Changes the status along RN-AGE-030. Missed and attended only from the
     * start of the appointment on (RN-AGE-033); attended goes back to confirmed
     * only on the day of the appointment, with a reason (RN-AGE-036). Whether
     * the time is still free when a cancelled or missed one comes back is the
     * caller's check (RN-AGE-010).
     *
     * @throws DomainException INVALID_STATUS_TRANSITION, APPOINTMENT_NOT_STARTED, or VALIDATION_FAILED (REVERSAL_REASON_REQUIRED)
     */
    public function changeStatus(AppointmentStatus $to, ?FreeText $reason, Uuid $by, Uuid $eventId, DateTimeImmutable $now, CalendarDate $today): void
    {
        $from = $this->status;
        $reverting = $from === AppointmentStatus::Attended;

        if (! $from->canBecome($to) || ($reverting && ! $today->equals($this->time->date))) {
            throw new DomainException(
                ErrorKind::BusinessRule,
                'INVALID_STATUS_TRANSITION',
                'Esta mudança de status não é permitida.',
                [],
                null,
                [new Reason('INVALID_STATUS_TRANSITION', 'Esta mudança de status não é permitida.', ['from' => $from->value, 'to' => $to->value])],
            );
        }

        if (($to === AppointmentStatus::Missed || $to === AppointmentStatus::Attended) && $now < $this->startsAt) {
            throw DomainException::businessRule('APPOINTMENT_NOT_STARTED', 'Falta e atendimento só podem ser marcados a partir do horário de início.');
        }

        if ($reverting && $reason === null) {
            throw DomainException::businessRule(
                'VALIDATION_FAILED',
                'Há dados inválidos. Corrija os campos indicados.',
                new Violation('REVERSAL_REASON_REQUIRED', 'Informe o motivo para desfazer o atendimento.', 'reason'),
            );
        }

        $this->status = $to;
        $this->updatedAt = $now;

        $this->recordThat(new AppointmentStatusChanged($eventId, $this->id, $now, $from, $to, $by, $reason));
    }

    /**
     * Marks or clears "reminder done" (RN-AGE-031), only while scheduled or
     * confirmed, without touching the status. Marking again keeps the first mark.
     *
     * @throws DomainException REMINDER_NOT_ALLOWED
     */
    public function markReminder(bool $done, Uuid $by, DateTimeImmutable $at): void
    {
        if ($this->status !== AppointmentStatus::Scheduled && $this->status !== AppointmentStatus::Confirmed) {
            throw DomainException::businessRule('REMINDER_NOT_ALLOWED', 'O lembrete só vale para agendamentos agendados ou confirmados.');
        }

        if ($done && $this->reminderDoneAt !== null) {
            return;
        }

        $this->reminderDoneAt = $done ? $at : null;
        $this->reminderDoneBy = $done ? $by : null;
        $this->updatedAt = $at;
    }

    /** The note may be changed, or cleared, in any status (RN-AGE-015). */
    public function changeNote(?FreeText $note, DateTimeImmutable $at): void
    {
        $this->note = $note;
        $this->updatedAt = $at;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function professionalId(): Uuid
    {
        return $this->professionalId;
    }

    public function kind(): AppointmentKind
    {
        return $this->kind;
    }

    public function patientId(): ?Uuid
    {
        return $this->patientId;
    }

    public function description(): ?FreeText
    {
        return $this->description;
    }

    public function note(): ?FreeText
    {
        return $this->note;
    }

    public function time(): AppointmentTime
    {
        return $this->time;
    }

    public function startsAt(): DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function endsAt(): DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function status(): AppointmentStatus
    {
        return $this->status;
    }

    public function reminderDoneAt(): ?DateTimeImmutable
    {
        return $this->reminderDoneAt;
    }

    public function reminderDoneBy(): ?Uuid
    {
        return $this->reminderDoneBy;
    }

    public function createdBy(): Uuid
    {
        return $this->createdBy;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
