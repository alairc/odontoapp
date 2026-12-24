<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Security;

use DateTimeImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use OdontoApp\IdentityAccess\Application\Port\LoginThrottle;
use OdontoApp\IdentityAccess\Domain\ValueObject\LoginAttempts;

/**
 * Failed logins in the cache (Redis in production), as a list of instants that
 * expires with the memory of LoginAttempts. The instants come from the use case's
 * Clock, so the rules are tested with FrozenClock.
 */
final readonly class CacheLoginThrottle implements LoginThrottle
{
    private const string PREFIX = 'identity:login-failures:';

    public function __construct(private Cache $cache) {}

    public function attempts(string $key): LoginAttempts
    {
        $stored = $this->cache->get(self::PREFIX.$key);

        if (! is_array($stored)) {
            return new LoginAttempts;
        }

        $failures = [];
        foreach ($stored as $instant) {
            $parsed = is_string($instant) ? DateTimeImmutable::createFromFormat('U.u', $instant) : false;

            if ($parsed !== false) {
                $failures[] = $parsed;
            }
        }

        return new LoginAttempts($failures);
    }

    public function save(string $key, LoginAttempts $attempts): void
    {
        $this->cache->put(
            self::PREFIX.$key,
            array_map(static fn (DateTimeImmutable $failure): string => $failure->format('U.u'), $attempts->failures),
            LoginAttempts::MEMORY_SECONDS,
        );
    }

    public function clear(string $key): void
    {
        $this->cache->forget(self::PREFIX.$key);
    }
}
