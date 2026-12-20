<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * One entry on a professional's agenda (RN-AGE-001): a treatment for an active
 * patient (RN-AGE-011) or a commitment with a description (RN-AGE-012), on one
 * day (RN-AGE-005), with an optional note (RN-AGE-015).
 *
 * The aggregate keeps the instants of its start and end, read on the clinic's
 * clock when it was scheduled: the database refuses two active appointments
 * that overlap on the same agenda (RN-AGE-010, T-156). Whether the time is free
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
            $createdBy, $createdAt, $createdAt,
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
            $createdBy, $createdAt, $createdAt,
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
        Uuid $createdBy,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
        int $version,
        DateTimeZone $timeZone,
    ): self {
        $appointment = new self(
            $id, $clinicId, $professionalId, $kind, $patientId, $description, $note,
            AppointmentTime::between($startsAt, $endsAt, $timeZone), $startsAt, $endsAt, $status,
            $createdBy, $createdAt, $updatedAt,
        );
        $appointment->restoreVersion($version);

        return $appointment;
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
