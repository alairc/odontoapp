<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Anamnesis;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

interface AnamnesisLinkRepository
{
    /**
     * @throws DomainException ANAMNESIS_LINK_NOT_FOUND (404), also for another clinic's (ADR-0004)
     */
    public function get(Uuid $id): AnamnesisLink;

    /**
     * @throws DomainException VERSION_CONFLICT when someone else changed it meanwhile, or opened another link of the patient
     */
    public function save(AnamnesisLink $link): void;

    /** The patient's link neither used nor revoked, expired or not; there is at most one (D-081). */
    public function openOf(Uuid $patientId): ?AnamnesisLink;
}
