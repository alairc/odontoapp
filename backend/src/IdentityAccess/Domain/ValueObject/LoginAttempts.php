<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain\ValueObject;

use DateTimeImmutable;

/**
 * Recent failed logins of one e-mail + IP (RN-IAM-017, D-032):
 *
 * - 5 failures within 1 minute lock the login until the oldest of them is
 *   1 minute old;
 * - 3 failures within 15 minutes require the proof-of-work captcha.
 *
 * Failures older than 15 minutes are forgotten. A successful login clears them.
 */
final readonly class LoginAttempts
{
    public const int LOCK_AFTER = 5;

    public const int LOCK_WINDOW_SECONDS = 60;

    public const int CAPTCHA_AFTER = 3;

    public const int MEMORY_SECONDS = 900;

    /** @var list<DateTimeImmutable> failures, oldest first */
    public array $failures;

    /**
     * @param  list<DateTimeImmutable>  $failures
     */
    public function __construct(array $failures = [])
    {
        usort($failures, static fn (DateTimeImmutable $a, DateTimeImmutable $b): int => $a <=> $b);
        $this->failures = $failures;
    }

    /** The same attempts plus a failure now, without the ones too old to matter. */
    public function withFailure(DateTimeImmutable $now): self
    {
        return new self([...$this->within($now, self::MEMORY_SECONDS), $now]);
    }

    public function isLocked(DateTimeImmutable $now): bool
    {
        return count($this->within($now, self::LOCK_WINDOW_SECONDS)) >= self::LOCK_AFTER;
    }

    /** Whole seconds until the lock ends (at least 1); 0 when not locked. */
    public function retryAfterSeconds(DateTimeImmutable $now): int
    {
        $recent = $this->within($now, self::LOCK_WINDOW_SECONDS);

        if (count($recent) < self::LOCK_AFTER) {
            return 0;
        }

        // The lock ends when only LOCK_AFTER - 1 failures remain in the window.
        $oldest = $recent[count($recent) - self::LOCK_AFTER];
        $ends = self::micro($oldest) + self::LOCK_WINDOW_SECONDS * 1_000_000;

        return max(1, intdiv($ends - self::micro($now) + 999_999, 1_000_000));
    }

    public function requiresCaptcha(DateTimeImmutable $now): bool
    {
        return count($this->within($now, self::MEMORY_SECONDS)) >= self::CAPTCHA_AFTER;
    }

    /**
     * Failures in the last $seconds, up to now.
     *
     * @return list<DateTimeImmutable>
     */
    private function within(DateTimeImmutable $now, int $seconds): array
    {
        $since = self::micro($now) - $seconds * 1_000_000;
        $until = self::micro($now);

        return array_values(array_filter(
            $this->failures,
            static fn (DateTimeImmutable $failure): bool => self::micro($failure) > $since && self::micro($failure) <= $until,
        ));
    }

    /** Microseconds since the epoch: instants compared as integers, whatever the time zone. */
    private static function micro(DateTimeImmutable $instant): int
    {
        return (int) $instant->format('U') * 1_000_000 + (int) $instant->format('u');
    }
}
