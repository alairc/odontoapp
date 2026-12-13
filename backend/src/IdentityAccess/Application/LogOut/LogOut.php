<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\LogOut;

use OdontoApp\IdentityAccess\Application\Port\SessionAuthenticator;

/** Ends the current session. Works without one, so it can always be called. */
final readonly class LogOut
{
    public function __construct(private SessionAuthenticator $session) {}

    public function handle(): void
    {
        $this->session->end();
    }
}
