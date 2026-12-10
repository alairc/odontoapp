<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * E-mail address, trimmed and in lower case, so two spellings of the same
 * address compare equal here as they do in the citext column (RN-IAM-011).
 * At most 254 characters (RFC 5321); the domain needs a dot.
 */
final readonly class Email
{
    private const int MAX_LENGTH = 254;

    public string $value;

    public function __construct(string $value)
    {
        $value = strtolower(trim($value));

        if (
            strlen($value) > self::MAX_LENGTH
            || filter_var($value, FILTER_VALIDATE_EMAIL) === false
            || preg_match('/@[^@.]+(\.[^@.]+)+$/', $value) !== 1
        ) {
            throw DomainException::businessRule('EMAIL_INVALID', 'E-mail inválido.');
        }

        $this->value = $value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
