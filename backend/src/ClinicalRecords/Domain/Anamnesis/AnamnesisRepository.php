<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Anamnesis;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

interface AnamnesisRepository
{
    /**
     * @throws DomainException ANAMNESIS_NOT_FOUND (404), also for another clinic's (ADR-0004)
     */
    public function get(Uuid $id): Anamnesis;

    /**
     * @throws DomainException VERSION_CONFLICT when someone else changed it meanwhile
     */
    public function save(Anamnesis $anamnesis): void;

    /**
     * @return list<Anamnesis> newest first; the first is the current (RN-PRO-012)
     */
    public function ofPatient(Uuid $patientId): array;

    /**
     * The current version of each given patient that has one (RN-PRO-012).
     *
     * @param  list<Uuid>  $patientIds
     * @return array<string, Anamnesis> patient id => current version
     */
    public function currentOf(array $patientIds): array;
}
