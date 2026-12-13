<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Domain\ValueObject;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * A single-use recovery code (RN-BKO-012): ten characters of Base32 shown as
 * "xxxxx-xxxxx", 50 random bits each. Only its SHA-256 is stored: the codes are
 * random and long enough that a slow hash adds nothing, and the hash lets the
 * code be found without comparing against every one.
 */
final readonly class RecoveryCode
{
    public const int COUNT = 10;

    private const string ALPHABET = 'abcdefghijklmnopqrstuvwxyz234567';

    private function __construct(public string $value) {}

    /**
     * @param  string  $randomBytes  at least 10 random bytes; one character per byte
     */
    public static function fromRandomBytes(#[SensitiveParameter] string $randomBytes): self
    {
        if (strlen($randomBytes) < 10) {
            throw new InvalidArgumentException('A recovery code needs 10 random bytes.');
        }

        $chars = '';
        foreach (str_split(substr($randomBytes, 0, 10)) as $byte) {
            $chars .= self::ALPHABET[ord($byte) % 32];
        }

        return new self(substr($chars, 0, 5).'-'.substr($chars, 5));
    }

    /** The hash of a code as the operator typed it: case, spaces and the hyphen do not matter. */
    public static function hashOf(#[SensitiveParameter] string $typed): string
    {
        return hash('sha256', str_replace(['-', ' '], '', strtolower(trim($typed))));
    }

    public function hash(): string
    {
        return self::hashOf($this->value);
    }

    /** Whether the typed text has the shape of a recovery code (and not of a TOTP code). */
    public static function looksLikeOne(#[SensitiveParameter] string $typed): bool
    {
        return preg_match('/^[a-z2-7]{10}$/D', str_replace(['-', ' '], '', strtolower(trim($typed)))) === 1;
    }
}
