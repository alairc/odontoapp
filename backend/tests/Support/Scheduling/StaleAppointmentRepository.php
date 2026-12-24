<?php

declare(strict_types=1);

namespace Tests\Support\Scheduling;

use DateTimeImmutable;
use OdontoApp\Scheduling\Domain\Appointment;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The reading of a request that lost the race (CA-AGE-003): when it looked,
 * the other booking was not committed yet, so it sees the agenda empty. Saving
 * goes to the real repository, where the database has the last word (T-156).
 */
final readonly class StaleAppointmentRepository implements AppointmentRepository
{
    public function __construct(private AppointmentRepository $inner) {}

    public function find(Uuid $id): ?Appointment
    {
        return $this->inner->find($id);
    }

    public function get(Uuid $id): Appointment
    {
        return $this->inner->get($id);
    }

    public function save(Appointment $appointment): void
    {
        $this->inner->save($appointment);
    }

    public function statusHistory(Uuid $id): array
    {
        return $this->inner->statusHistory($id);
    }

    public function activeOverlapping(Uuid $professionalId, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt, ?Uuid $except = null): array
    {
        return [];
    }

    public function activeBetween(?Uuid $professionalId, DateTimeImmutable $from, ?DateTimeImmutable $until = null): array
    {
        return $this->inner->activeBetween($professionalId, $from, $until);
    }

    public function between(Uuid $professionalId, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        return $this->inner->between($professionalId, $from, $until);
    }

    public function ofPatients(Uuid $professionalId, array $patientIds, DateTimeImmutable $now, bool $upcoming, int $limit): array
    {
        return $this->inner->ofPatients($professionalId, $patientIds, $now, $upcoming, $limit);
    }

    public function professionalsWithActiveFrom(DateTimeImmutable $from): array
    {
        return $this->inner->professionalsWithActiveFrom($from);
    }

    public function releasedBetween(Uuid $professionalId, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        return $this->inner->releasedBetween($professionalId, $from, $until);
    }

    public function patientOverlapping(Uuid $patientId, Uuid $exceptProfessionalId, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): array
    {
        return [];
    }
}
