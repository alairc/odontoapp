<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;
use SensitiveParameter;

/**
 * The secret of an invitation link (RN-IAM-010): 32 random bytes in base64url.
 * Only its SHA-256 hash is stored (ADR-0004 §5); the token itself goes only into
 * the e-mail.
 */
final readonly class InvitationToken
{
    private const string FORMAT = '/^[A-Za-z0-9_-]{43}$/D';

    private function __construct(public string $value) {}

    public static function generate(): self
    {
        return new self(rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='));
    }

    /**
     * A malformed token is answered as an unknown one: the caller learns nothing.
     *
     * @throws DomainException INVITATION_NOT_FOUND
     */
    public static function fromInput(#[SensitiveParameter] string $value): self
    {
        if (preg_match(self::FORMAT, $value) !== 1) {
            throw self::notFound();
        }

        return new self($value);
    }

    /** What the database keeps and looks up: lower-case hex SHA-256. */
    public function hash(): string
    {
        return hash('sha256', $this->value);
    }

    public static function notFound(): DomainException
    {
        return DomainException::notFound('INVITATION_NOT_FOUND', 'Convite não encontrado. Confira o link ou peça um novo convite.');
    }
}
