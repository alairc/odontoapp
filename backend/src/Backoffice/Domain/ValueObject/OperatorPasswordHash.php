<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Domain\ValueObject;

use InvalidArgumentException;

/** A stored operator password hash. The plain password is never kept. */
final readonly class OperatorPasswordHash
{
    public function __construct(public string $value)
    {
        if (trim($value) === '') {
            throw new InvalidArgumentException('A password hash cannot be empty.');
        }
    }
}
