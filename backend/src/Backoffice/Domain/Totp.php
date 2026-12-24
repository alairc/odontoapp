<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Domain;

use DateTimeImmutable;
use OdontoApp\Backoffice\Domain\ValueObject\TotpSecret;
use SensitiveParameter;

/**
 * Time-based one-time codes (RFC 6238, RN-BKO-009): HMAC-SHA1, 6 digits, steps
 * of 30 s. One step of tolerance either way absorbs clock drift of the phone.
 *
 * A code is accepted only for a step later than the last one accepted from the
 * same operator (RN-BKO-013): the same code twice in its window is refused, and
 * so is an older one.
 */
final class Totp
{
    public const int STEP_SECONDS = 30;

    public const int DIGITS = 6;

    /** Steps accepted before and after the current one. */
    public const int DRIFT_STEPS = 1;

    public static function step(DateTimeImmutable $at): int
    {
        return intdiv($at->getTimestamp(), self::STEP_SECONDS);
    }

    public static function codeAt(TotpSecret $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), $secret->bytes, true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($binary % 10 ** self::DIGITS), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * The step the code belongs to, if it is valid now and newer than the last
     * accepted one; null otherwise. Spaces typed in the middle are ignored.
     */
    public static function match(TotpSecret $secret, #[SensitiveParameter] string $code, DateTimeImmutable $now, ?int $lastAcceptedStep): ?int
    {
        $code = str_replace(' ', '', $code);

        if (preg_match('/^\d{'.self::DIGITS.'}$/D', $code) !== 1) {
            return null;
        }

        $current = self::step($now);
        $matched = null;

        for ($step = $current - self::DRIFT_STEPS; $step <= $current + self::DRIFT_STEPS; $step++) {
            if (hash_equals(self::codeAt($secret, $step), $code)) {
                $matched = $step;
            }
        }

        if ($matched === null || ($lastAcceptedStep !== null && $matched <= $lastAcceptedStep)) {
            return null;
        }

        return $matched;
    }
}
