<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Authorization;

/**
 * The Actor of the current request, for the controllers of every module to pass
 * to their use case. Read once per request (RN-IAM-027).
 */
interface CurrentActor
{
    /**
     * Without a logged-in user the adapter fails as the framework's
     * unauthenticated error (401); the "auth" middleware stops that earlier.
     */
    public function get(): Actor;
}
