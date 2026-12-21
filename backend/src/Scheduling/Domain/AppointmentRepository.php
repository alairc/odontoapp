<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use DateTimeImmutable;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\StatusChange;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

interface AppointmentRepository
{
    public function find(Uuid $id): ?Appointment;

    /**
     * @throws DomainException APPOINTMENT_NOT_FOUND, also for an appointment of another clinic (ADR-0004)
     */
    public function get(Uuid $id): Appointment;

    /**
     * Saves the appointment and the status changes it recorded (RN-AGE-034).
     *
     * @throws DomainException APPOINTMENT_CONFLICT when another active appointment took the time first (RN-AGE-010), or VERSION_CONFLICT
     */
    public function save(Appointment $appointment): void;

    /**
     * The status history of the appointment, oldest first.
     *
     * @return list<StatusChange>
     */
    public function statusHistory(Uuid $id): array;

    /**
     * The active appointments of the professional that share some time with
     * [startsAt, endsAt) (RN-AGE-004, RN-AGE-010), by start, leaving out the
     * one being moved.
     *
     * @return list<Appointment>
     */
    public function activeOverlapping(Uuid $professionalId, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt, ?Uuid $except = null): array;

    /**
     * The active appointments of the professional (or, with null, of every
     * agenda of the clinic) that end after `from` and, when given, start
     * before `until`, by start.
     *
     * @return list<Appointment>
     */
    public function activeBetween(?Uuid $professionalId, DateTimeImmutable $from, ?DateTimeImmutable $until = null): array;

    /**
     * The professionals with an active appointment that ends after `from`,
     * whether they still have an agenda or not (RN-AGE-047).
     *
     * @return list<Uuid>
     */
    public function professionalsWithActiveFrom(DateTimeImmutable $from): array;

    /**
     * The active treatments of the patient, on the agenda of other
     * professionals, that share some time with [startsAt, endsAt) (RN-AGE-016), by start.
     *
     * @return list<Appointment>
     */
    public function patientOverlapping(Uuid $patientId, Uuid $exceptProfessionalId, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): array;

    /**
     * Every appointment of the professional, in any status, that shares some
     * time with [from, until), by start: what the agenda shows (RN-AGE-041).
     *
     * @return list<Appointment>
     */
    public function between(Uuid $professionalId, DateTimeImmutable $from, DateTimeImmutable $until): array;

    /**
     * The times freed on the agenda that start in [from, until) (RN-AGE-051):
     * those of cancelled appointments and the old times of rescheduled ones,
     * by start, without repeats. Whether each is still free is the caller's check.
     *
     * @return list<AppointmentTime>
     */
    public function releasedBetween(Uuid $professionalId, DateTimeImmutable $from, DateTimeImmutable $until): array;

    /**
     * The professional's appointments of the given patients, in any status
     * (RN-AGE-045): upcoming (ending after `now`, the soonest first) or past
     * (the latest first), at most `limit`.
     *
     * @param  list<Uuid>  $patientIds
     * @return list<Appointment>
     */
    public function ofPatients(Uuid $professionalId, array $patientIds, DateTimeImmutable $now, bool $upcoming, int $limit): array;
}
