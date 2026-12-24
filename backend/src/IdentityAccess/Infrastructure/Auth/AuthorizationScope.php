<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Auth;

use OdontoApp\IdentityAccess\Application\Authorization\RequestGrants;

/**
 * What the authorization remembers during one request or job: the Actor and
 * the grants. start() forgets both; the API middleware and the queue call it
 * before each request and each job (RN-IAM-027).
 */
final readonly class AuthorizationScope
{
    public function __construct(
        private RequestGrants $grants,
        private SessionCurrentActor $actor,
    ) {}

    public function start(): void
    {
        $this->grants->reset();
        $this->actor->reset();
    }
}
