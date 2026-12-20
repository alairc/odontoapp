<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

interface AppointmentRepository
{
    public function find(Uuid $id): ?Appointment;

    /**
     * @throws DomainException APPOINTMENT_CONFLICT when another active appointment took the time first (RN-AGE-010), or VERSION_CONFLICT
     */
    public function save(Appointment $appointment): void;

    /**
     * The active appointments of the professional that share some time with
     * [startsAt, endsAt) (RN-AGE-004, RN-AGE-010), by start.
     *
     * @return list<Appointment>
     */
    public function activeOverlapping(Uuid $professionalId, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): array;

    /**
     * The active treatments of the patient, on the agenda of other
     * professionals, that share some time with [startsAt, endsAt) (RN-AGE-016), by start.
     *
     * @return list<Appointment>
     */
    public function patientOverlapping(Uuid $patientId, Uuid $exceptProfessionalId, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): array;
}
