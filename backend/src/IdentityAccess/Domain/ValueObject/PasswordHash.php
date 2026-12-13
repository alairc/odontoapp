<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain\ValueObject;

use InvalidArgumentException;

/** A stored password hash. The plain password is never kept. */
final readonly class PasswordHash
{
    public function __construct(public string $value)
    {
        if (trim($value) === '') {
            throw new InvalidArgumentException('A password hash cannot be empty.');
        }
    }
}
