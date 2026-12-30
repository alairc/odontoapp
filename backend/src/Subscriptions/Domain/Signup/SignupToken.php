<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Signup;

use SensitiveParameter;

/** The secret of the link that confirms the e-mail (RN-ASS-021): 256 random bits, base64url. Only the hash is stored. */
final readonly class SignupToken
{
    private function __construct(public string $value) {}

    public static function generate(): self
    {
        return new self(rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='));
    }

    public static function hashOf(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    public function hash(): string
    {
        return self::hashOf($this->value);
    }
}
