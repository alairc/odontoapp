<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\RequestSignup;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The request is kept either way; emailed is false when the link did not go out (RN-NOT-006). */
final readonly class RequestedSignup
{
    public function __construct(
        public Uuid $signupId,
        public string $email,
        public bool $emailed,
    ) {}
}
