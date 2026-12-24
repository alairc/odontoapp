<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain;

use DateInterval;
use DateTimeImmutable;
use OdontoApp\IdentityAccess\Domain\Event\InvitationIssued;
use OdontoApp\IdentityAccess\Domain\ValueObject\MemberProfile;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A single-use link, valid for 72 hours, through which a person becomes a user
 * of the clinic (RN-IAM-010). It carries who the person will be: e-mail, profile
 * and whether they are the account's titular (RN-IAM-014). The link's token is
 * kept only as a hash.
 */
final class Invitation extends AggregateRoot
{
    public const string VALIDITY = 'PT72H';

    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly string $tokenHash,
        private readonly Email $email,
        private readonly MemberProfile $profile,
        private readonly bool $titular,
        private readonly ?Uuid $invitedBy,
        private readonly DateTimeImmutable $issuedAt,
        private readonly DateTimeImmutable $expiresAt,
        private ?DateTimeImmutable $acceptedAt,
        private ?Uuid $acceptedBy,
        private ?DateTimeImmutable $revokedAt = null,
    ) {}

    public static function issue(
        Uuid $id,
        Uuid $clinicId,
        string $tokenHash,
        Email $email,
        MemberProfile $profile,
        bool $titular,
        ?Uuid $invitedBy,
        Uuid $eventId,
        DateTimeImmutable $now,
    ): self {
        $invitation = new self($id, $clinicId, $tokenHash, $email, $profile, $titular, $invitedBy, $now, $now->add(new DateInterval(self::VALIDITY)), null, null);
        $invitation->recordThat(new InvitationIssued($eventId, $id, $now));

        return $invitation;
    }

    /** Rebuilds a stored invitation (repository only). */
    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        string $tokenHash,
        Email $email,
        MemberProfile $profile,
        bool $titular,
        ?Uuid $invitedBy,
        DateTimeImmutable $issuedAt,
        DateTimeImmutable $expiresAt,
        ?DateTimeImmutable $acceptedAt,
        ?Uuid $acceptedBy,
        ?DateTimeImmutable $revokedAt,
        int $version,
    ): self {
        $invitation = new self($id, $clinicId, $tokenHash, $email, $profile, $titular, $invitedBy, $issuedAt, $expiresAt, $acceptedAt, $acceptedBy, $revokedAt);
        $invitation->restoreVersion($version);

        return $invitation;
    }

    /**
     * @throws DomainException INVITATION_ALREADY_USED, INVITATION_REVOKED or INVITATION_EXPIRED
     */
    public function assertUsable(DateTimeImmutable $now): void
    {
        if ($this->acceptedAt !== null) {
            throw DomainException::conflict('INVITATION_ALREADY_USED', 'Este convite já foi usado. Faça login com o seu e-mail e senha.');
        }

        if ($this->revokedAt !== null) {
            throw DomainException::businessRule('INVITATION_REVOKED', 'Este convite não vale mais: foi cancelado ou trocado por um mais recente. Use o link do último e-mail que você recebeu ou peça um novo convite a quem convidou você.');
        }

        if ($now >= $this->expiresAt) {
            throw DomainException::businessRule('INVITATION_EXPIRED', 'Este convite expirou. Peça um novo convite a quem convidou você.');
        }
    }

    /**
     * The link stops working, because a new invitation replaces it (RN-BKO-025).
     * Revoking twice keeps the first instant.
     *
     * @throws DomainException INVITATION_ALREADY_USED
     */
    public function revoke(DateTimeImmutable $now): void
    {
        if ($this->acceptedAt !== null) {
            throw DomainException::conflict('INVITATION_ALREADY_USED', 'Este convite já foi usado. Faça login com o seu e-mail e senha.');
        }

        $this->revokedAt ??= $now;
    }

    /**
     * Uses the link: it never works again (RN-IAM-010).
     *
     * @throws DomainException INVITATION_ALREADY_USED, INVITATION_REVOKED or INVITATION_EXPIRED
     */
    public function accept(Uuid $userId, DateTimeImmutable $now): void
    {
        $this->assertUsable($now);

        $this->acceptedAt = $now;
        $this->acceptedBy = $userId;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function tokenHash(): string
    {
        return $this->tokenHash;
    }

    public function email(): Email
    {
        return $this->email;
    }

    public function profile(): MemberProfile
    {
        return $this->profile;
    }

    public function isForTitular(): bool
    {
        return $this->titular;
    }

    public function invitedBy(): ?Uuid
    {
        return $this->invitedBy;
    }

    public function issuedAt(): DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function expiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function acceptedAt(): ?DateTimeImmutable
    {
        return $this->acceptedAt;
    }

    public function acceptedBy(): ?Uuid
    {
        return $this->acceptedBy;
    }

    public function revokedAt(): ?DateTimeImmutable
    {
        return $this->revokedAt;
    }
}
