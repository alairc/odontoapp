<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Domain;

use DateTimeImmutable;
use OdontoApp\Patients\Domain\Event\PatientRegistered;
use OdontoApp\Patients\Domain\Event\PatientRemoved;
use OdontoApp\Patients\Domain\Event\PatientUpdated;
use OdontoApp\Patients\Domain\ValueObject\PatientData;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A patient of the clinic (PRD-002). Only the name is required, so the quick
 * registration of the agenda stays quick (RN-PAC-002). The clinic is the tenant
 * of the request (ADR-0004), never a field of the patient's data.
 *
 * Removing is logical (RN-PAC-030): a removed patient leaves the lists and
 * the searches, keeps its record for the history, and is no longer edited.
 */
final class Patient extends AggregateRoot
{
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private PatientData $data,
        private readonly DateTimeImmutable $registeredAt,
        private DateTimeImmutable $updatedAt,
        private ?DateTimeImmutable $removedAt = null,
        private ?Uuid $removedBy = null,
    ) {}

    public static function register(Uuid $id, Uuid $clinicId, PatientData $data, Uuid $eventId, DateTimeImmutable $registeredAt): self
    {
        $patient = new self($id, $clinicId, $data, $registeredAt, $registeredAt);
        $patient->recordThat(new PatientRegistered($eventId, $id, $registeredAt));

        return $patient;
    }

    /** Rebuilds a stored patient (repository only). */
    public static function restore(Uuid $id, Uuid $clinicId, PatientData $data, DateTimeImmutable $registeredAt, DateTimeImmutable $updatedAt, int $version, ?DateTimeImmutable $removedAt = null, ?Uuid $removedBy = null): self
    {
        $patient = new self($id, $clinicId, $data, $registeredAt, $updatedAt, $removedAt, $removedBy);
        $patient->restoreVersion($version);

        return $patient;
    }

    /** The record is replaced by what was typed: the form sends the whole patient (PRD-002 §2.1). */
    /**
     * @throws DomainException PATIENT_REMOVED (409)
     */
    public function update(PatientData $data, Uuid $eventId, DateTimeImmutable $updatedAt): void
    {
        $this->assertNotRemoved();
        $this->data = $data;
        $this->updatedAt = $updatedAt;
        $this->recordThat(new PatientUpdated($eventId, $this->id, $updatedAt));
    }

    /**
     * @throws DomainException PATIENT_REMOVED (409) when it was already removed
     */
    public function remove(Uuid $by, Uuid $eventId, DateTimeImmutable $removedAt): void
    {
        $this->assertNotRemoved();
        $this->removedAt = $removedAt;
        $this->removedBy = $by;
        $this->updatedAt = $removedAt;
        $this->recordThat(new PatientRemoved($eventId, $this->id, $removedAt));
    }

    public function isRemoved(): bool
    {
        return $this->removedAt instanceof DateTimeImmutable;
    }

    public function removedAt(): ?DateTimeImmutable
    {
        return $this->removedAt;
    }

    public function removedBy(): ?Uuid
    {
        return $this->removedBy;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function data(): PatientData
    {
        return $this->data;
    }

    public function registeredAt(): DateTimeImmutable
    {
        return $this->registeredAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @throws DomainException PATIENT_REMOVED (409)
     */
    public function assertNotRemoved(): void
    {
        if ($this->isRemoved()) {
            throw DomainException::conflict('PATIENT_REMOVED', 'Este paciente foi excluído.');
        }
    }
}
