<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Anamnesis;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A link for the patient to fill the anamnesis online (RN-PRO-016): tied to a
 * patient and a clinic, valid until it expires, used once, and revocable. It
 * is open while neither used nor revoked; it opens while open and not expired.
 * Sending the answers uses it (RN-PRO-017). Only the token's hash is kept.
 */
final class AnamnesisLink extends AggregateRoot
{
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $patientId,
        private readonly string $tokenHash,
        private readonly Uuid $issuedBy,
        private readonly DateTimeImmutable $issuedAt,
        private readonly DateTimeImmutable $expiresAt,
        private ?DateTimeImmutable $usedAt,
        private ?Uuid $anamnesisId,
        private ?Uuid $revokedBy,
        private ?DateTimeImmutable $revokedAt,
    ) {}

    public static function issue(Uuid $id, Uuid $clinicId, Uuid $patientId, AnamnesisLinkToken $token, Uuid $by, DateTimeImmutable $at, DateTimeImmutable $expiresAt): self
    {
        return new self($id, $clinicId, $patientId, $token->hash(), $by, $at, $expiresAt, null, null, null, null);
    }

    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $patientId,
        string $tokenHash,
        Uuid $issuedBy,
        DateTimeImmutable $issuedAt,
        DateTimeImmutable $expiresAt,
        ?DateTimeImmutable $usedAt,
        ?Uuid $anamnesisId,
        ?Uuid $revokedBy,
        ?DateTimeImmutable $revokedAt,
        int $version,
    ): self {
        $link = new self($id, $clinicId, $patientId, $tokenHash, $issuedBy, $issuedAt, $expiresAt, $usedAt, $anamnesisId, $revokedBy, $revokedAt);
        $link->restoreVersion($version);

        return $link;
    }

    /**
     * Revokes it, expired or not, as long as it was neither used nor revoked
     * (RN-PRO-016); a new link of the patient revokes the open one (D-081).
     *
     * @throws DomainException ANAMNESIS_LINK_NOT_OPEN
     */
    public function revoke(Uuid $by, DateTimeImmutable $at): void
    {
        if (! $this->isOpen()) {
            throw DomainException::businessRule('ANAMNESIS_LINK_NOT_OPEN', 'Este link já foi usado ou revogado.');
        }

        $this->revokedBy = $by;
        $this->revokedAt = $at;
    }

    /**
     * Uses it for the anamnesis the patient sent (RN-PRO-017): once only.
     *
     * @throws DomainException ANAMNESIS_LINK_EXPIRED
     */
    public function use(Uuid $anamnesisId, DateTimeImmutable $at): void
    {
        if (! $this->opensAt($at)) {
            throw AnamnesisLinkToken::expired();
        }

        $this->usedAt = $at;
        $this->anamnesisId = $anamnesisId;
    }

    /** Neither used nor revoked. */
    public function isOpen(): bool
    {
        return $this->usedAt === null && $this->revokedAt === null;
    }

    /** Open and not expired: the patient can still fill it. */
    public function opensAt(DateTimeImmutable $at): bool
    {
        return $this->isOpen() && $at < $this->expiresAt;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function patientId(): Uuid
    {
        return $this->patientId;
    }

    public function tokenHash(): string
    {
        return $this->tokenHash;
    }

    public function issuedBy(): Uuid
    {
        return $this->issuedBy;
    }

    public function issuedAt(): DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function expiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function usedAt(): ?DateTimeImmutable
    {
        return $this->usedAt;
    }

    public function anamnesisId(): ?Uuid
    {
        return $this->anamnesisId;
    }

    public function revokedBy(): ?Uuid
    {
        return $this->revokedBy;
    }

    public function revokedAt(): ?DateTimeImmutable
    {
        return $this->revokedAt;
    }
}
