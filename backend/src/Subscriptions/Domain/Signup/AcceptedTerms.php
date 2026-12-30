<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Signup;

use DateTimeImmutable;

/** The versions of the Terms of Use and of the Privacy Policy accepted, when and from which IP (RN-ASS-020). */
final readonly class AcceptedTerms
{
    public function __construct(
        public string $termsVersion,
        public string $privacyVersion,
        public DateTimeImmutable $acceptedAt,
        public string $ip,
    ) {}
}
