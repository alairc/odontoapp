<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\Error;

use InvalidArgumentException;

/**
 * Stable error codes are SCREAMING_SNAKE_CASE (ADR-0002 §3): the front-end
 * translates from the code, never from the text.
 */
final class ErrorCode
{
    private const string PATTERN = '/^[A-Z][A-Z0-9]*(_[A-Z0-9]+)*$/';

    /**
     * A malformed code or an empty message is a programming error, not a domain one.
     */
    public static function assertValid(string $code, string $message): void
    {
        if (preg_match(self::PATTERN, $code) !== 1) {
            throw new InvalidArgumentException("Error code must be SCREAMING_SNAKE_CASE, got '{$code}'.");
        }

        if (trim($message) === '') {
            throw new InvalidArgumentException("Error {$code} needs a message for the user.");
        }
    }
}
