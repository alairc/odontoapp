<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain;

use DateTimeImmutable;
use OdontoApp\IdentityAccess\Domain\Event\UserJoined;
use OdontoApp\IdentityAccess\Domain\ValueObject\MemberProfile;
use OdontoApp\IdentityAccess\Domain\ValueObject\PasswordHash;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A person who logs in to one clinic (RN-IAM-019, D-027). The e-mail is the
 * login, unique on the whole platform (RN-IAM-011). The titular is the user
 * created with the account, one per account (RN-IAM-014).
 *
 * The login and the link to the clinic are separate concepts; in v1 a user has
 * exactly one clinic, kept here as clinic_id (D-027).
 */
final class User extends AggregateRoot
{
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Email $email,
        private MemberProfile $profile,
        private readonly bool $titular,
        private PasswordHash $passwordHash,
        private readonly DateTimeImmutable $joinedAt,
        private DateTimeImmutable $passwordChangedAt,
        private DateTimeImmutable $updatedAt,
        private ?DateTimeImmutable $deactivatedAt = null,
    ) {}

    /** The person of an accepted invitation becomes a user (RN-IAM-010). */
    public static function join(Uuid $id, Invitation $invitation, PasswordHash $passwordHash, Uuid $eventId, DateTimeImmutable $now): self
    {
        $user = new self($id, $invitation->clinicId(), $invitation->email(), $invitation->profile(), $invitation->isForTitular(), $passwordHash, $now, $now, $now, null);
        $user->recordThat(new UserJoined($eventId, $id, $now));

        return $user;
    }

    /** Rebuilds a stored user (repository only). */
    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Email $email,
        MemberProfile $profile,
        bool $titular,
        PasswordHash $passwordHash,
        DateTimeImmutable $joinedAt,
        DateTimeImmutable $passwordChangedAt,
        DateTimeImmutable $updatedAt,
        int $version,
        ?DateTimeImmutable $deactivatedAt = null,
    ): self {
        $user = new self($id, $clinicId, $email, $profile, $titular, $passwordHash, $joinedAt, $passwordChangedAt, $updatedAt, $deactivatedAt);
        $user->restoreVersion($version);

        return $user;
    }

    /**
     * Removing a user deactivates them (RN-IAM-015, RN-IAM-036): login and
     * sessions stop at once, the e-mail stays reserved and the name stays on
     * everything they recorded. Who may do it is UserRemoval's.
     *
     * @throws DomainException USER_ALREADY_REMOVED (409)
     */
    public function deactivate(DateTimeImmutable $now): void
    {
        if ($this->deactivatedAt !== null) {
            throw DomainException::conflict('USER_ALREADY_REMOVED', 'Este usuário já foi removido.');
        }

        $this->deactivatedAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Brings a removed user back, with the permissions they had (RN-IAM-036).
     *
     * @throws DomainException USER_NOT_REMOVED (409)
     */
    public function reactivate(DateTimeImmutable $now): void
    {
        if ($this->deactivatedAt === null) {
            throw DomainException::conflict('USER_NOT_REMOVED', 'Este usuário está ativo.');
        }

        $this->deactivatedAt = null;
        $this->updatedAt = $now;
    }

    public function isActive(): bool
    {
        return $this->deactivatedAt === null;
    }

    public function deactivatedAt(): ?DateTimeImmutable
    {
        return $this->deactivatedAt;
    }

    /** The other sessions end because their stored hash no longer matches (RN-IAM-018). */
    public function changePassword(PasswordHash $passwordHash, DateTimeImmutable $now): void
    {
        $this->passwordHash = $passwordHash;
        $this->passwordChangedAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Professional ↔ Collaborator (RN-IAM-024), with the agenda colour and CRO of
     * the new kind; the name stays. Who may do it is PermissionManagement's.
     */
    public function changeKind(MemberProfile $profile, DateTimeImmutable $now): void
    {
        if (! $profile->name->equals($this->profile->name)) {
            throw new \InvalidArgumentException('A change of kind keeps the name.');
        }

        $this->profile = $profile;
        $this->updatedAt = $now;
    }

    /**
     * Name, agenda colour and CRO (RN-IAM-016), with users.edit; the kind stays
     * (it changes through changeKind) and so does the e-mail (RN-IAM-031).
     */
    public function changeProfile(MemberProfile $profile, DateTimeImmutable $now): void
    {
        if ($profile->kind !== $this->profile->kind) {
            throw new \InvalidArgumentException('A change of data keeps the kind.');
        }

        $this->profile = $profile;
        $this->updatedAt = $now;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function email(): Email
    {
        return $this->email;
    }

    public function profile(): MemberProfile
    {
        return $this->profile;
    }

    public function isTitular(): bool
    {
        return $this->titular;
    }

    public function passwordHash(): PasswordHash
    {
        return $this->passwordHash;
    }

    public function joinedAt(): DateTimeImmutable
    {
        return $this->joinedAt;
    }

    public function passwordChangedAt(): DateTimeImmutable
    {
        return $this->passwordChangedAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
