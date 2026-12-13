<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain;

/**
 * The captcha of the login (RN-IAM-017, D-032): a proof of work served by the
 * application itself, with no third-party script. The browser looks for a
 * solution such that SHA-256("<challenge>:<solution>") starts with at least
 * <difficulty> zero bits; checking it costs one hash.
 */
final class ProofOfWork
{
    /** The solution is a decimal counter; a longer one is refused without hashing. */
    private const string SOLUTION = '/^[0-9]{1,20}$/D';

    public static function isSolved(string $challenge, string $solution, int $difficulty): bool
    {
        if (preg_match(self::SOLUTION, $solution) !== 1) {
            return false;
        }

        return self::leadingZeroBits(hash('sha256', "{$challenge}:{$solution}", true)) >= $difficulty;
    }

    /** Zero bits at the start of a binary string. */
    public static function leadingZeroBits(string $bytes): int
    {
        $bits = 0;

        foreach (str_split(bin2hex($bytes)) as $nibble) {
            $value = intval($nibble, 16);

            if ($value !== 0) {
                return $bits + match (true) {
                    $value >= 8 => 0,
                    $value >= 4 => 1,
                    $value >= 2 => 2,
                    default => 3,
                };
            }

            $bits += 4;
        }

        return $bits;
    }
}
