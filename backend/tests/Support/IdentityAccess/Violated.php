<?php

declare(strict_types=1);

namespace Tests\Support\IdentityAccess;

use Closure;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use PHPUnit\Framework\AssertionFailedError;

/** The error a piece of code throws, read as data for an assertion. */
final class Violated
{
    /**
     * [code, field] of every violation, or [[code, null]] for an error without violations.
     *
     * @return list<array{string, ?string}>
     */
    public static function fields(Closure $work): array
    {
        $error = self::error($work);

        return $error->violations === []
            ? [[$error->errorCode, null]]
            : array_map(static fn (Violation $v): array => [$v->code, $v->field], $error->violations);
    }

    public static function error(Closure $work): DomainException
    {
        try {
            $work();
        } catch (DomainException $error) {
            return $error;
        }

        throw new AssertionFailedError('Expected a DomainException.');
    }
}
