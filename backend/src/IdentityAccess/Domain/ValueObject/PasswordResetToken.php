<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;
use SensitiveParameter;

/** The secret of a password reset link (RN-IAM-035): 256 random bits, base64url. */
final readonly class PasswordResetToken
{
    private const string FORMAT = '/^[A-Za-z0-9_-]{43}$/D';

    private function __construct(public string $value) {}

    public static function generate(): self
    {
        return new self(rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='));
    }

    /**
     * A malformed token is answered as an unknown one.
     *
     * @throws DomainException PASSWORD_RESET_NOT_FOUND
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
        return DomainException::notFound('PASSWORD_RESET_NOT_FOUND', 'Link de recuperação não encontrado. Confira o link ou peça um novo na tela de login.');
    }
}
