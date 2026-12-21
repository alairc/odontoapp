<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\WorkingHours;

use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Only an active professional of the clinic has an agenda (RN-AGE-001). A
 * collaborator, a removed professional (RN-AGE-047) or a user of another clinic
 * is "not found", as any resource of another account (ADR-0004). Read on the
 * spot through IdentityAccess (T-155).
 */
final readonly class ProfessionalAgendas
{
    public function __construct(private ClinicProfessionals $professionals) {}

    /** An active professional of the clinic: a collaborator, a removed one or one of another clinic has no agenda (RN-AGE-047). */
    public function hasAgenda(Uuid $professionalId): bool
    {
        return $this->professionals->isActiveProfessional($professionalId);
    }

    /**
     * @throws DomainException PROFESSIONAL_NOT_FOUND
     */
    public function assertHasAgenda(Uuid $professionalId): void
    {
        if (! $this->hasAgenda($professionalId)) {
            throw DomainException::notFound('PROFESSIONAL_NOT_FOUND', 'Profissional não encontrado.');
        }
    }
}
