<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Domain\ValueObject;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * The shared secret of an authenticator app (RN-BKO-009): 160 random bits, as
 * RFC 4226 recommends for HMAC-SHA1, shown to the operator in Base32. It is
 * stored only encrypted (RN-BKO-015); this object exists only in memory.
 */
final readonly class TotpSecret
{
    public const int BYTES = 20;

    private const string ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private function __construct(public string $bytes) {}

    public static function fromBytes(#[SensitiveParameter] string $bytes): self
    {
        if (strlen($bytes) !== self::BYTES) {
            throw new InvalidArgumentException('A TOTP secret has '.self::BYTES.' bytes.');
        }

        return new self($bytes);
    }

    public static function fromBase32(#[SensitiveParameter] string $encoded): self
    {
        $encoded = strtoupper(rtrim($encoded, '='));
        $bits = '';

        foreach (str_split($encoded) as $char) {
            $value = strpos(self::ALPHABET, $char);

            if ($value === false) {
                throw new InvalidArgumentException('A TOTP secret in Base32 has only A-Z and 2-7.');
            }

            $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $bytes .= chr(((int) bindec($byte)) & 0xFF);
            }
        }

        return self::fromBytes($bytes);
    }

    /** Base32 without padding, the form authenticator apps accept (RFC 4648). */
    public function base32(): string
    {
        $bits = '';
        foreach (str_split($this->bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            $encoded .= self::ALPHABET[(int) bindec(str_pad($chunk, 5, '0'))];
        }

        return $encoded;
    }
}
