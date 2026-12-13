<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain;

/**
 * What the user is (RN-IAM-013). The legacy "Admin" type does not exist: the
 * account's titular is a flag of the user, not a kind (RN-IAM-014). Stored as
 * text + CHECK.
 */
enum UserKind: string
{
    /** A dentist: has an agenda, may be responsible for a plan and manage permissions. */
    case Professional = 'professional';

    /** Front desk, finance and the like. */
    case Collaborator = 'collaborator';
}
