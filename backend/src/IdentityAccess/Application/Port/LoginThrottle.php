<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use OdontoApp\IdentityAccess\Domain\ValueObject\LoginAttempts;

/**
 * Keeps the recent failed logins per e-mail + IP (RN-IAM-017). The key is
 * already a hash: neither the e-mail nor the IP is stored in clear.
 */
interface LoginThrottle
{
    public function attempts(string $key): LoginAttempts;

    public function save(string $key, LoginAttempts $attempts): void;

    public function clear(string $key): void;
}
