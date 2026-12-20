<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The agendas of the current clinic (ADR-0004): one per professional. */
interface AgendaRepository
{
    /** The professional's agenda, or null while nobody has changed it (the default grid rules it). */
    public function findByProfessional(Uuid $professionalId): ?Agenda;

    /**
     * Writes a new agenda or the changes of a stored one, with all its grid versions.
     *
     * @throws DomainException VERSION_CONFLICT when someone saved it first
     */
    public function save(Agenda $agenda): void;
}
