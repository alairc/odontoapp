<?php

declare(strict_types=1);

namespace Tests\Support\IdentityAccess;

use OdontoApp\IdentityAccess\Domain\ProofOfWork;
use PHPUnit\Framework\AssertionFailedError;

/** Solves a proof-of-work challenge the way the browser does (D-032). */
final class Captcha
{
    public static function solve(string $challenge, int $difficulty): string
    {
        for ($counter = 0; $counter < 10_000_000; $counter++) {
            if (ProofOfWork::isSolved($challenge, (string) $counter, $difficulty)) {
                return (string) $counter;
            }
        }

        throw new AssertionFailedError('No solution found.');
    }

    /** A solution that does not solve the challenge. */
    public static function wrong(string $challenge, int $difficulty): string
    {
        for ($counter = 0; $counter < 10_000_000; $counter++) {
            if (! ProofOfWork::isSolved($challenge, (string) $counter, $difficulty)) {
                return (string) $counter;
            }
        }

        throw new AssertionFailedError('Every solution works.');
    }
}
