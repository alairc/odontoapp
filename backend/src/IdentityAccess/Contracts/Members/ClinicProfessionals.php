<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Members;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The professionals of the current clinic, for other modules (rule 1): the
 * reference dentist of a patient (RN-PAC-009) is one of them.
 */
interface ClinicProfessionals
{
    /** The user is a Professional of the current clinic and was not removed (RN-IAM-013, RN-IAM-036). */
    public function isActiveProfessional(Uuid $userId): bool;

    /**
     * The names of the given users of the current clinic, removed ones too,
     * so that their past work keeps a name (RN-AGE-047). A user of another
     * clinic is left out (ADR-0004).
     *
     * @param  list<Uuid>  $userIds
     * @return array<string, string> user id => name
     */
    public function names(array $userIds): array;
}
