<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use DateTimeImmutable;

/** A proof-of-work challenge for the browser to solve (D-032). */
final readonly class CaptchaChallenge
{
    public function __construct(
        public string $challenge,
        public int $difficulty,
        public DateTimeImmutable $expiresAt,
    ) {}
}
