<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Invitations of the current tenant (ADR-0004). */
interface InvitationRepository
{
    public function add(Invitation $invitation): void;

    /**
     * Saves a changed invitation, checking the version it was read with.
     *
     * @throws DomainException VERSION_CONFLICT (409), e.g. the same link accepted twice at once
     */
    public function save(Invitation $invitation): void;

    /**
     * @throws DomainException INVITATION_NOT_FOUND (404), also for another clinic's invitation
     */
    public function get(Uuid $id): Invitation;

    /**
     * The invitations of the titular still waiting: not accepted, not revoked,
     * expired or not (RN-BKO-025), oldest first.
     *
     * @return list<Invitation>
     */
    public function pendingForTitular(): array;
}
