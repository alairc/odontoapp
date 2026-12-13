<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\LogIn;

use SensitiveParameter;

final readonly class LogInCommand
{
    public function __construct(
        public string $email,
        #[SensitiveParameter] public string $password,
        /** The client's IP, as the edge resolved it from the trusted proxies. */
        public string $ip,
        public ?string $captchaChallenge = null,
        public ?string $captchaSolution = null,
    ) {}
}
