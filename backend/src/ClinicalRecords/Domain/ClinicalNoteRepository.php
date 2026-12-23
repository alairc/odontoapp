<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

interface ClinicalNoteRepository
{
    /**
     * @throws DomainException CLINICAL_NOTE_NOT_FOUND (404), also for another clinic's note
     */
    public function get(Uuid $id): ClinicalNote;

    /**
     * Inserts a new note or updates a stored one at its version, and stores its
     * new versions; nothing is ever deleted (ADR-0010).
     *
     * @throws DomainException VERSION_CONFLICT (409) when someone saved it first
     */
    public function save(ClinicalNote $note): void;

    /**
     * Every evolution and addendum of the patient, annulled ones included:
     * evolutions by day of the visit and then by recording, newest first;
     * addenda oldest first (RN-PRO-007).
     *
     * @return list<ClinicalNote>
     */
    public function ofPatient(Uuid $patientId): array;
}
