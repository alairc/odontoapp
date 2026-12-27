<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Anamnesis;

use OdontoApp\Shared\Domain\Error\DomainException;
use SensitiveParameter;

/**
 * The secret of an anamnesis link (RN-PRO-016): 32 random bytes in base64url,
 * opaque. Only its SHA-256 hash is stored; the token itself goes only to the
 * patient (e-mail or the copied link).
 */
final readonly class AnamnesisLinkToken
{
    private const string FORMAT = '/^[A-Za-z0-9_-]{43}$/D';

    private function __construct(public string $value) {}

    public static function generate(): self
    {
        return new self(rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='));
    }

    /**
     * A malformed token is answered as an expired one: the caller learns
     * nothing (RN-PRO-017).
     *
     * @throws DomainException ANAMNESIS_LINK_EXPIRED
     */
    public static function fromInput(#[SensitiveParameter] string $value): self
    {
        if (preg_match(self::FORMAT, $value) !== 1) {
            throw self::expired();
        }

        return new self($value);
    }

    /** What the database keeps and looks up: lower-case hex SHA-256. */
    public function hash(): string
    {
        return hash('sha256', $this->value);
    }

    /** The one answer for a link that does not open, whatever the reason (RN-PRO-017, D-081). */
    public static function expired(): DomainException
    {
        return DomainException::notFound('ANAMNESIS_LINK_EXPIRED', 'Este link expirou.');
    }
}
