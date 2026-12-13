<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Authorization;

use InvalidArgumentException;

/**
 * A permission of the catalog: a stable key "<area>.<action>" (ADR-0015 §1).
 * Once published, a key never changes meaning (RN-IAM-030). A malformed key is
 * a programming error, not user input.
 */
final readonly class Permission
{
    private const string KEY = '/^[a-z]+\.[a-z]+(_[a-z]+)*$/D';

    public function __construct(public string $key)
    {
        if (preg_match(self::KEY, $key) !== 1) {
            throw new InvalidArgumentException("Invalid permission key: {$key}");
        }
    }

    public function equals(self $other): bool
    {
        return $this->key === $other->key;
    }
}
