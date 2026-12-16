<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A link to set a new password, mailed on request (RN-IAM-035, D-056): it
 * works once, for 60 minutes, and a newer request replaces it. Only the hash of
 * the token is kept.
 */
final class PasswordReset extends AggregateRoot
{
    public const int VALID_MINUTES = 60;

    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $userId,
        private readonly string $tokenHash,
        private readonly DateTimeImmutable $issuedAt,
        private readonly DateTimeImmutable $expiresAt,
        private ?DateTimeImmutable $usedAt,
        private ?DateTimeImmutable $revokedAt,
    ) {}

    public static function issue(Uuid $id, Uuid $clinicId, Uuid $userId, string $tokenHash, DateTimeImmutable $now): self
    {
        return new self($id, $clinicId, $userId, $tokenHash, $now, $now->modify('+'.self::VALID_MINUTES.' minutes'), null, null);
    }

    /** Rebuilds a stored link (repository only). */
    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $userId,
        string $tokenHash,
        DateTimeImmutable $issuedAt,
        DateTimeImmutable $expiresAt,
        ?DateTimeImmutable $usedAt,
        ?DateTimeImmutable $revokedAt,
        int $version,
    ): self {
        $reset = new self($id, $clinicId, $userId, $tokenHash, $issuedAt, $expiresAt, $usedAt, $revokedAt);
        $reset->restoreVersion($version);

        return $reset;
    }

    /**
     * Used, replaced and expired links all answer the same: ask for a new one.
     *
     * @throws DomainException PASSWORD_RESET_INVALID (422)
     */
    public function assertUsable(DateTimeImmutable $now): void
    {
        if ($this->usedAt !== null || $this->revokedAt !== null || $now >= $this->expiresAt) {
            throw self::invalid();
        }
    }

    /**
     * @throws DomainException PASSWORD_RESET_INVALID
     */
    public function use(DateTimeImmutable $now): void
    {
        $this->assertUsable($now);
        $this->usedAt = $now;
    }

    /** A newer request replaces this link; revoking twice keeps the first instant. */
    public function revoke(DateTimeImmutable $now): void
    {
        if ($this->usedAt === null) {
            $this->revokedAt ??= $now;
        }
    }

    public static function invalid(): DomainException
    {
        return DomainException::businessRule('PASSWORD_RESET_INVALID', 'Este link de recuperação não vale mais. Peça um novo na tela de login.');
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function userId(): Uuid
    {
        return $this->userId;
    }

    public function tokenHash(): string
    {
        return $this->tokenHash;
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

    public function revokedAt(): ?DateTimeImmutable
    {
        return $this->revokedAt;
    }
}
